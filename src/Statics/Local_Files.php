<?php

namespace GFPDF\Statics;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/* Exit if accessed directly */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The local folders PDFs may load files from
 *
 * @since 6.18.2
 */
class Local_Files {

	/**
	 * The folders PDFs may load local files from
	 *
	 * @return string[]
	 *
	 * @since 6.18.2
	 */
	public static function get_allowed_folders(): array {
		$folders = array_merge(
			[
				ABSPATH,
				static::get_home_folder(),
				WP_CONTENT_DIR,
				wp_upload_dir()['basedir'],
			],
			\GPDFAPI::get_misc_class()->get_managed_folders()
		);

		/**
		 * Add or remove the folders PDFs may load local files from. A file reached through a symlink must have the
		 * symlink's target folder listed too
		 *
		 * @param string[] $folders Absolute folder paths
		 *
		 * @since 6.18.2
		 */
		$folders = (array) apply_filters( 'gfpdf_allowed_local_folders', $folders );

		/* A callback may return anything, so keep only non-empty strings */
		return array_values( array_diff( array_filter( $folders, 'is_string' ), [ '' ] ) );
	}

	/**
	 * Check a local file sits inside a folder PDFs may load files from
	 *
	 * @param string   $path
	 * @param string[] $extra_folders Allowed for this check only
	 *
	 * @return bool
	 *
	 * @since 6.18.2
	 */
	public static function is_allowed( $path, array $extra_folders = [] ): bool {
		/* Compare both as given and resolved, so symlinked plugins, themes and uploads keep working */
		$files = array_filter(
			[ wp_normalize_path( $path ), static::resolve( $path ) ],
			function ( $file ) {
				return ! preg_match( '#(^|/)\.\.(/|$)#', $file );
			}
		);

		$folders = [];
		foreach ( array_merge( static::get_allowed_folders(), $extra_folders ) as $folder ) {
			$folders[] = trailingslashit( wp_normalize_path( $folder ) );
			$folders[] = trailingslashit( static::resolve( $folder ) );
		}

		foreach ( $files as $file ) {
			foreach ( array_unique( $folders ) as $folder ) {
				if ( strpos( $file, $folder ) === 0 ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The upload folder Gravity Forms recorded for an entry's file, which gform_upload_path can move outside the web root
	 *
	 * @param string $url
	 * @param int    $entry_id
	 *
	 * @return array{url: string, path: string}|null Both with a trailing slash
	 *
	 * @since 6.18.2
	 */
	public static function get_file_upload_root( $url, $entry_id ): ?array {
		if ( $entry_id < 1 ) {
			return null;
		}

		$root = \GF_Field_FileUpload::get_file_upload_path_info( $url, $entry_id );
		if ( empty( $root['url'] ) || empty( $root['path'] ) ) {
			return null;
		}

		return [
			'url'  => trailingslashit( $root['url'] ),
			'path' => trailingslashit( $root['path'] ),
		];
	}

	/**
	 * The upload folders Gravity Forms recorded for an entry's File Upload files, when not already allowed
	 *
	 * @param array|mixed $form
	 * @param array|mixed $entry
	 *
	 * @return string[]
	 *
	 * @since 6.18.2
	 */
	public static function get_entry_upload_folders( $form, $entry ): array {
		$entry_id = (int) ( $entry['id'] ?? 0 );
		if ( $entry_id < 1 ) {
			return [];
		}

		$folders = [];
		foreach ( \GFAPI::get_fields_by_type( $form, [ 'fileupload', 'image_hopper', 'image_hopper_post' ] ) as $field ) {
			/* An inactive add-on's field has no to_array() */
			if ( ! $field instanceof \GF_Field_FileUpload ) {
				continue;
			}

			foreach ( $field->to_array( \GFFormsModel::get_lead_field_value( $entry, $field ) ) as $url ) {
				$root = is_string( $url ) ? static::get_file_upload_root( $url, $entry_id ) : null;
				if ( $root !== null ) {
					$folders[ $root['path'] ] = $root['path'];
				}
			}
		}

		return array_values(
			array_filter(
				$folders,
				function ( $folder ) {
					return ! static::is_allowed( $folder );
				}
			)
		);
	}

	/**
	 * Check a resolved file path sits inside a folder
	 *
	 * @param string|false $file   A realpath() result
	 * @param string       $folder
	 *
	 * @return bool
	 *
	 * @since 6.18.2
	 */
	public static function is_in_folder( $file, $folder ): bool {
		if ( $file === false ) {
			return false;
		}

		$folder = realpath( $folder );

		return $folder !== false && strpos( $file, rtrim( $folder, '/\\' ) . DIRECTORY_SEPARATOR ) === 0;
	}

	/**
	 * The site root, above ABSPATH for a WordPress subdirectory install. Not get_home_path(), which can be / in cron or CLI
	 *
	 * @return string
	 *
	 * @since 6.18.2
	 */
	public static function get_home_folder(): string {
		$home     = untrailingslashit( set_url_scheme( get_option( 'home' ), 'http' ) );
		$site     = set_url_scheme( get_option( 'siteurl' ), 'http' );
		$relative = '/' . trim( str_ireplace( $home, '', $site ), '/' ) . '/';
		$abspath  = wp_normalize_path( ABSPATH );

		if ( $relative !== '//' && strcasecmp( substr( $abspath, -strlen( $relative ) ), $relative ) === 0 ) {
			return substr( $abspath, 0, 1 - strlen( $relative ) );
		}

		return $abspath;
	}

	/**
	 * Resolve symlinks and relative segments, falling back to the path as given
	 *
	 * @param string $path
	 *
	 * @return string
	 *
	 * @since 6.18.2
	 */
	protected static function resolve( $path ): string {
		$real = realpath( $path );

		return wp_normalize_path( $real !== false ? $real : $path );
	}
}
