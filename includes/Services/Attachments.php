<?php
/**
 * File attachments for chat messages and ticket replies.
 *
 * Files arrive in the same request as their message, are fully validated
 * before anything is saved, are stored under random names in private storage,
 * and are only served through a permission-checked, signed, expiring URL.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Storage\PrivateStorage;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Logger;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Attachments {

	public const MAX_PER_MESSAGE = 5;
	public const URL_TTL         = HOUR_IN_SECONDS;

	/**
	 * Detected types accepted for each extension. Word and Excel files are ZIP
	 * packages, so they are also opened and checked in contents_safe().
	 */
	private const MIME_MAP = array(
		'jpg'  => array( 'image/jpeg' ),
		'jpeg' => array( 'image/jpeg' ),
		'png'  => array( 'image/png' ),
		'gif'  => array( 'image/gif' ),
		'webp' => array( 'image/webp' ),
		'pdf'  => array( 'application/pdf' ),
		'txt'  => array( 'text/plain' ),
		'csv'  => array( 'text/csv', 'text/plain' ),
		'doc'  => array( 'application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office' ),
		'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream' ),
		'xls'  => array( 'application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.ms-office' ),
		'xlsx' => array( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream' ),
	);

	/** Content types that are never accepted, whatever the extension says. */
	private const DANGEROUS = array( 'text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/javascript', 'text/javascript', 'application/x-php', 'text/x-php', 'application/x-httpd-php', 'application/x-sh', 'text/x-shellscript', 'application/x-executable', 'application/x-msdownload', 'application/x-dosexec' );

	private const INLINE = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );

	/**
	 * Flattens WordPress REST file params ("files[]" or "file") into a list.
	 *
	 * @param array<string,mixed> $params From WP_REST_Request::get_file_params().
	 * @return array<int,array{name:string,tmp_name:string,error:int,size:int}>
	 */
	public static function from_request( array $params ): array {
		$out = array();
		foreach ( array( 'files', 'file' ) as $key ) {
			if ( empty( $params[ $key ] ) || ! is_array( $params[ $key ] ) ) {
				continue;
			}
			$entry = $params[ $key ];
			if ( is_array( $entry['name'] ?? null ) ) {
				foreach ( array_keys( $entry['name'] ) as $i ) {
					$out[] = array(
						'name'     => (string) $entry['name'][ $i ],
						'tmp_name' => (string) $entry['tmp_name'][ $i ],
						'error'    => (int) $entry['error'][ $i ],
						'size'     => (int) $entry['size'][ $i ],
					);
				}
			} else {
				$out[] = array(
					'name'     => (string) ( $entry['name'] ?? '' ),
					'tmp_name' => (string) ( $entry['tmp_name'] ?? '' ),
					'error'    => (int) ( $entry['error'] ?? UPLOAD_ERR_NO_FILE ),
					'size'     => (int) ( $entry['size'] ?? 0 ),
				);
			}
		}
		return array_values( array_filter( $out, static fn( $f ) => UPLOAD_ERR_NO_FILE !== $f['error'] ) );
	}

	/**
	 * Validates every file before anything is saved.
	 *
	 * @param array<int,array{name:string,tmp_name:string,error:int,size:int}> $files
	 * @return array<int,array<string,mixed>>|\WP_Error Files with ext and mime added.
	 */
	public static function validate( array $files ) {
		if ( ! $files ) {
			return array();
		}
		if ( ! Settings::get( 'attachments_enabled' ) ) {
			return new \WP_Error( 'attachments_disabled', __( 'File uploads are turned off.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( count( $files ) > self::MAX_PER_MESSAGE ) {
			/* translators: %d: maximum files */
			return new \WP_Error( 'too_many_files', sprintf( __( 'Attach up to %d files at a time.', 'softtara-live-chat' ), self::MAX_PER_MESSAGE ), array( 'status' => 400 ) );
		}
		$max     = (int) Settings::get( 'attachment_max_mb' ) * MB_IN_BYTES;
		$allowed = explode( ',', (string) Settings::get( 'attachment_types' ) );
		$finfo   = function_exists( 'finfo_open' ) ? finfo_open( FILEINFO_MIME_TYPE ) : false;
		$checked = array();

		foreach ( $files as $file ) {
			$name = sanitize_file_name( wp_basename( $file['name'] ) );
			$fail = static fn( string $code, string $message ) => new \WP_Error(
				$code,
				$message,
				array(
					'status' => 400,
					'file'   => $name,
				)
			);

			if ( UPLOAD_ERR_OK !== $file['error'] ) {
				return $fail( 'upload_failed', __( 'The file did not upload completely. Try again.', 'softtara-live-chat' ) );
			}
			if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
				return $fail( 'upload_failed', __( 'The file did not upload completely. Try again.', 'softtara-live-chat' ) );
			}
			$size = (int) filesize( $file['tmp_name'] );
			if ( $size <= 0 ) {
				return $fail( 'empty_file', __( 'The file is empty.', 'softtara-live-chat' ) );
			}
			if ( $size > $max ) {
				/* translators: %d: size limit in MB */
				return $fail( 'file_too_large', sprintf( __( 'Files can be up to %d MB.', 'softtara-live-chat' ), (int) Settings::get( 'attachment_max_mb' ) ) );
			}
			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( '' === $ext || ! in_array( $ext, $allowed, true ) ) {
				return $fail( 'file_type', __( 'That type of file is not accepted.', 'softtara-live-chat' ) );
			}
			$detected = $finfo ? (string) finfo_file( $finfo, $file['tmp_name'] ) : '';
			if ( '' === $detected || in_array( $detected, self::DANGEROUS, true ) ) {
				return $fail( 'file_type', __( 'That type of file is not accepted.', 'softtara-live-chat' ) );
			}
			if ( isset( self::MIME_MAP[ $ext ] ) ) {
				if ( ! in_array( $detected, self::MIME_MAP[ $ext ], true ) ) {
					return $fail( 'file_mismatch', __( 'The file’s contents do not match its name.', 'softtara-live-chat' ) );
				}
			} else {
				$wp = wp_check_filetype_and_ext( $file['tmp_name'], $name );
				if ( empty( $wp['ext'] ) || empty( $wp['type'] ) ) {
					return $fail( 'file_type', __( 'That type of file is not accepted.', 'softtara-live-chat' ) );
				}
			}
			if ( ! self::contents_safe( (string) $file['tmp_name'], $ext, $detected ) ) {
				return $fail( 'file_type', __( 'That type of file is not accepted.', 'softtara-live-chat' ) );
			}
			$checked[] = $file + array(
				'clean_name' => $name,
				'ext'        => $ext,
				'mime'       => $detected,
				'bytes'      => $size,
			);
		}
		if ( $finfo ) {
			finfo_close( $finfo );
		}
		return $checked;
	}

	/** Extensions never allowed inside an Office document or a text file. */
	private const CODE_EXTENSIONS = array( 'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phps', 'inc', 'js', 'mjs', 'cjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'sh', 'bash', 'py', 'pl', 'rb', 'cgi', 'asp', 'aspx', 'jsp', 'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'vbs', 'ps1', 'jar', 'htaccess', 'zip', 'rar', '7z', 'gz', 'tar' );

	/**
	 * Looks inside files whose container could carry code.
	 *
	 * - Word and Excel files (.docx, .xlsx) are ZIP containers: every entry is
	 *   listed and the file is refused unless it has the parts of a real
	 *   document, no macros, no unsafe paths and no scripts, executables or
	 *   nested archives.
	 * - Text files (.txt, .csv) are refused if they contain PHP or script tags.
	 * - Every other accepted type was already matched by its detected content.
	 */
	private static function contents_safe( string $path, string $ext, string $detected ): bool {
		if ( in_array( $ext, array( 'docx', 'xlsx' ), true ) ) {
			return self::office_package_safe( $path, 'docx' === $ext ? 'word/' : 'xl/' );
		}
		if ( 'application/zip' === $detected ) {
			return false; // Plain archives are never accepted.
		}
		if ( in_array( $ext, array( 'txt', 'csv' ), true ) || str_starts_with( $detected, 'text/' ) ) {
			$head = (string) file_get_contents( $path, false, null, 0, 1048576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the uploaded temporary file, not a URL.
			return ! preg_match( '/<\?(php|=)|<script\b/i', $head );
		}
		return true;
	}

	private static function office_package_safe( string $path, string $folder ): bool {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return false; // Without a way to look inside, the file is refused.
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			return false;
		}
		$count = $zip->numFiles;
		$ok    = $count > 0 && $count <= 2000 && false !== $zip->locateName( '[Content_Types].xml' );
		$main  = false;
		for ( $i = 0; $ok && $i < $count; $i++ ) {
			$entry = (string) $zip->getNameIndex( $i );
			$lower = strtolower( str_replace( '\\', '/', $entry ) );
			$ext   = strtolower( pathinfo( $lower, PATHINFO_EXTENSION ) );
			if ( '' === $lower || str_starts_with( $lower, '/' ) || str_contains( $lower, '../' ) || str_contains( $lower, ':' ) ) {
				$ok = false;
			} elseif ( in_array( $ext, self::CODE_EXTENSIONS, true ) || str_contains( $lower, 'vbaproject' ) ) {
				$ok = false;
			} elseif ( str_starts_with( $lower, $folder ) ) {
				$main = true;
			}
		}
		$zip->close();
		return $ok && $main;
	}

	/**
	 * Moves one browser upload into private storage through WordPress's own
	 * wp_handle_upload(), pointed at the private folder for this call only.
	 * The contents were already checked more strictly in validate(), so the
	 * type test here is not repeated; the file keeps its random name.
	 *
	 * @param array<string,mixed> $file Output of validate().
	 */
	private static function handle_upload( array $file, string $dir, string $sub, string $stored ): bool {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Worked out before the filter is added: base_dir() itself calls
		// wp_upload_dir(), which would run this filter again, endlessly.
		$base             = PrivateStorage::base_dir();
		$point_to_private = static function ( array $uploads ) use ( $dir, $sub, $base ): array {
			$uploads['path']    = $dir;
			$uploads['subdir']  = '/' . $sub;
			$uploads['basedir'] = $base;
			$uploads['url']     = '';
			$uploads['baseurl'] = '';
			$uploads['error']   = false;
			return $uploads;
		};
		// wp_handle_upload() takes the file array by reference.
		$upload = array(
			'name'     => $stored,
			'type'     => (string) $file['mime'],
			'tmp_name' => (string) $file['tmp_name'],
			'error'    => UPLOAD_ERR_OK,
			'size'     => (int) $file['bytes'],
		);
		add_filter( 'upload_dir', $point_to_private, PHP_INT_MAX );
		$result = wp_handle_upload(
			$upload,
			array(
				'test_form'                => false,
				'test_type'                => false,
				'unique_filename_callback' => static fn() => $stored,
			)
		);
		remove_filter( 'upload_dir', $point_to_private, PHP_INT_MAX );
		return empty( $result['error'] ) && ! empty( $result['file'] ) && wp_normalize_path( $result['file'] ) === wp_normalize_path( $dir . '/' . $stored );
	}

	/**
	 * Stores validated files against a message.
	 *
	 * @param string $object_type conversation | ticket.
	 * @param array<int,array<string,mixed>> $files Output of validate().
	 * @return int[] Attachment ids stored.
	 */
	public static function store( string $object_type, int $object_id, int $message_id, string $uploader_type, ?int $uploader_id, array $files ): array {
		global $wpdb;
		if ( ! $files || ! PrivateStorage::prepare() ) {
			return array();
		}
		$sub = gmdate( 'Y/m' );
		$dir = PrivateStorage::base_dir() . '/' . $sub;
		if ( ! wp_mkdir_p( $dir ) ) {
			Logger::error( 'attachment_dir_failed', array( 'object_type' => $object_type ) );
			return array();
		}
		$ids = array();
		foreach ( $files as $file ) {
			$stored = bin2hex( random_bytes( 16 ) ) . '.' . $file['ext'];
			$target = $dir . '/' . $stored;
			if ( ! self::handle_upload( $file, $dir, $sub, $stored ) ) {
				Logger::error(
					'attachment_store_failed',
					array(
						'object_type' => $object_type,
						'object_id'   => $object_id,
					)
				);
				continue;
			}
			chmod( $target, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			$wpdb->insert(
				Schema::table( 'attachments' ),
				array(
					'object_type'   => $object_type,
					'object_id'     => $object_id,
					'message_id'    => $message_id,
					'uploader_type' => $uploader_type,
					'uploader_id'   => $uploader_id,
					'original_name' => substr( $file['clean_name'], 0, 255 ),
					'stored_name'   => $sub . '/' . $stored,
					'mime_type'     => $file['mime'],
					'size_bytes'    => (int) $file['bytes'],
					'sha256'        => (string) hash_file( 'sha256', $target ),
					'created_at'    => Clock::now(),
				)
			);
			$ids[] = (int) $wpdb->insert_id;
		}
		return $ids;
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND deleted_at IS NULL', Schema::table( 'attachments' ), $id ) );
		return $row ? $row : null;
	}

	/**
	 * Attachment lists for many messages at once.
	 *
	 * @param int[]  $message_ids
	 * @param string $audience agent | visitor | customer.
	 * @return array<int,array<int,array<string,mixed>>> message id => attachments
	 */
	public static function for_messages( string $object_type, array $message_ids, string $audience ): array {
		global $wpdb;
		$message_ids = array_values( array_filter( array_map( 'intval', $message_ids ) ) );
		if ( ! $message_ids ) {
			return array();
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND deleted_at IS NULL AND message_id IN (' . implode( ',', array_fill( 0, count( $message_ids ), '%d' ) ) . ') ORDER BY id ASC', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'attachments' ), $object_type ), $message_ids )
			)
		);
		$map  = array();
		foreach ( $rows as $row ) {
			$map[ (int) $row->message_id ][] = self::to_array( $row, $audience );
		}
		return $map;
	}

	/** @return array<string,mixed> */
	public static function to_array( object $row, string $audience ): array {
		return array(
			'id'       => (int) $row->id,
			'name'     => $row->original_name,
			'size'     => (int) $row->size_bytes,
			'mime'     => $row->mime_type,
			'is_image' => in_array( $row->mime_type, self::INLINE, true ),
			'url'      => self::url( $row, $audience ),
		);
	}

	/** Signed, expiring download URL. The signature alone grants nothing. */
	public static function url( object $row, string $audience ): string {
		$exp  = time() + self::URL_TTL;
		$args = array(
			'exp' => $exp,
			'sig' => self::signature( (int) $row->id, $exp ),
		);
		if ( 'agent' === $audience ) {
			$args['_wpnonce'] = wp_create_nonce( 'wp_rest' );
		}
		return add_query_arg( $args, rest_url( 'softtara-live-chat/v1/attachments/' . (int) $row->id ) );
	}

	public static function signature( int $id, int $exp ): string {
		return hash_hmac( 'sha256', 'attachment|' . $id . '|' . $exp, wp_salt( 'auth' ) );
	}

	public static function signature_valid( int $id, int $exp, string $sig ): bool {
		return $exp >= time() && $exp <= time() + self::URL_TTL + 60 && hash_equals( self::signature( $id, $exp ), $sig );
	}

	public static function path( object $row ): ?string {
		if ( ! preg_match( '#^\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]{1,10}$#', (string) $row->stored_name ) ) {
			return null; // Never follow anything that is not a name we generated.
		}
		$path = PrivateStorage::base_dir() . '/' . $row->stored_name;
		return is_file( $path ) ? $path : null;
	}

	/**
	 * Streams a file and ends the request.
	 */
	public static function serve( object $row ): void {
		$path = self::path( $row );
		if ( ! $path ) {
			status_header( 404 );
			exit;
		}
		$inline   = in_array( $row->mime_type, self::INLINE, true );
		$filename = str_replace( array( '"', "\r", "\n" ), '', (string) $row->original_name );
		nocache_headers();
		header( 'Content-Type: ' . ( $inline ? $row->mime_type : 'application/octet-stream' ) );
		header( 'Content-Length: ' . (int) filesize( $path ) );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox" );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		header( 'Cache-Control: private, no-store' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/** Deletes every attachment of a chat or ticket, files included. */
	public static function delete_for_object( string $object_type, int $object_id ): int {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE object_type = %s AND object_id = %d', Schema::table( 'attachments' ), $object_type, $object_id ) );
		foreach ( $rows as $row ) {
			$path = self::path( $row );
			if ( $path ) {
				wp_delete_file( $path );
			}
		}
		$wpdb->delete(
			Schema::table( 'attachments' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			)
		);
		return count( $rows );
	}

	public static function register_hooks(): void {
		add_action( 'softtara_slcs_conversation_deleting', static fn( $id ) => self::delete_for_object( 'conversation', (int) $id ) );
		add_action( 'softtara_slcs_ticket_deleting', static fn( $id ) => self::delete_for_object( 'ticket', (int) $id ) );
	}

	public static function human_size( int $bytes ): string {
		return Text::clean_line( size_format( $bytes ), 20 );
	}
}
