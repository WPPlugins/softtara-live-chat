<?php
/**
 * Coarse browser / OS / device detection from the User-Agent header.
 * Only these three labels are stored, never the full header.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class UserAgent {

	/** @return array{browser:string,os:string,device:string} */
	public static function parse( string $ua ): array {
		$ua = substr( $ua, 0, 512 );
		if ( '' === $ua ) {
			return array(
				'browser' => '',
				'os'      => '',
				'device'  => '',
			);
		}
		$browser = '';
		foreach ( array(
			'Edge'             => '/Edg(e|A|iOS)?\//',
			'Opera'            => '/OPR\/|Opera/',
			'Samsung Internet' => '/SamsungBrowser/',
			'Firefox'          => '/Firefox\/|FxiOS/',
			'Chrome'           => '/Chrome\/|CriOS/',
			'Safari'           => '/Safari\//',
		) as $name => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				$browser = $name;
				break;
			}
		}
		$os = '';
		foreach ( array(
			'iOS'      => '/iPhone|iPad|iPod/',
			'Android'  => '/Android/',
			'ChromeOS' => '/CrOS/',
			'Windows'  => '/Windows/',
			'macOS'    => '/Mac OS X|Macintosh/',
			'Linux'    => '/Linux/',
		) as $name => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				$os = $name;
				break;
			}
		}
		if ( preg_match( '/iPad|Tablet|(Android(?!.*Mobile))/', $ua ) ) {
			$device = 'tablet';
		} elseif ( preg_match( '/Mobi|iPhone|iPod/', $ua ) ) {
			$device = 'mobile';
		} else {
			$device = 'desktop';
		}
		return array(
			'browser' => $browser,
			'os'      => $os,
			'device'  => $device,
		);
	}
}
