<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Archive {
	private static function root(): string {
		$base = realpath( ABSPATH );
		$root = dirname( $base ) . DIRECTORY_SEPARATOR . 'krone-finance-archive';
		if ( ! $base || 'local' !== wp_get_environment_type() || is_link( $root ) || realpath( $root ) !== $root ) {
			throw new \RuntimeException( 'Archivspeicher nicht verfügbar.' );
		}
		return $root;
	}

	private static function path( string $reference, bool $create = false ): string {
		if ( ! preg_match( '~^(assigned|unassigned)/[0-9]{4}/[0-9]{2}/[a-f0-9-]{36}/original\.pdf$~D', $reference ) ) {
			throw new \RuntimeException( 'Ungültige Speicherreferenz.' );
		}
		$path = self::root();
		foreach ( explode( '/', dirname( $reference ) ) as $part ) {
			$path .= DIRECTORY_SEPARATOR . $part;
			if ( $create && ! is_dir( $path ) ) {
				@mkdir( $path, 0700 );
			}
			if ( is_link( $path ) || realpath( $path ) !== $path ) {
				throw new \RuntimeException( 'Archivpfad nicht verfügbar.' );
			}
		}
		return $path . DIRECTORY_SEPARATOR . 'original.pdf';
	}

	public static function pdf( string $path ): string {
		$bytes = is_file( $path ) && ! is_link( $path ) ? @file_get_contents( $path ) : false;
		if ( ! $bytes || ! str_starts_with( $bytes, '%PDF-' ) || ! str_contains( substr( $bytes, -1024 ), '%%EOF' ) ) {
			throw new \RuntimeException( 'PDF fehlt oder ist unvollständig.' );
		}
		return $bytes;
	}

	public static function verified( array $document ): string {
		$bytes = self::pdf( self::path( $document['storage_reference'] ) );
		if ( strlen( $bytes ) !== (int) $document['file_size'] || ! hash_equals( $document['file_hash'], hash( 'sha256', $bytes ) ) ) {
			throw new \RuntimeException( 'Integritätsprüfung fehlgeschlagen.' );
		}
		return $bytes;
	}

	/** Publish only complete bytes. A retry verifies any previously published copy. */
	public static function publish( array $document, string $bytes ): void {
		$file = self::path( $document['storage_reference'], true );
		if ( ! file_exists( $file ) && ! is_link( $file ) ) {
			$temp = $file . '.' . wp_generate_uuid4() . '.part';
			$handle = @fopen( $temp, 'xb' );
			if ( ! $handle ) {
				throw new \RuntimeException( 'Archivspeicher nicht beschreibbar.' );
			}
			try {
				$ok = fwrite( $handle, $bytes ) === strlen( $bytes ) && fflush( $handle );
				fclose( $handle );
				if ( ! $ok || self::pdf( $temp ) !== $bytes || ! @link( $temp, $file ) ) {
					throw new \RuntimeException( 'Archivkopie konnte nicht bereitgestellt werden.' );
				}
			} finally {
				if ( is_resource( $handle ) ) {
					fclose( $handle );
				}
				@unlink( $temp );
			}
		}
		self::verified( $document );
	}

	/** Exclusively create a new copy. An existing file is never opened for writing. */
	public static function write( array $document, string $bytes ): void {
		$file = self::path( $document['storage_reference'], true );
		$handle = @fopen( $file, 'xb' );
		if ( ! $handle ) {
			throw new \RuntimeException( 'Archivdatei konnte nicht angelegt werden.' );
		}
		try {
			if ( fwrite( $handle, $bytes ) !== strlen( $bytes ) || ! fflush( $handle ) ) {
				throw new \RuntimeException( 'Archivdatei unvollständig.' );
			}
		} finally {
			fclose( $handle );
		}
		self::verified( $document );
	}
}
