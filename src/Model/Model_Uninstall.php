<?php

namespace GFPDF\Model;

use GFPDF\Helper\Helper_Abstract_Fields;
use GFPDF\Helper\Helper_Abstract_Form;
use GFPDF\Helper\Helper_Abstract_Model;
use GFPDF\Helper\Helper_Data;
use GFPDF\Helper\Helper_Form;
use GFPDF\Helper\Helper_Interface_Extension_Uninstaller;
use GFPDF\Helper\Helper_Misc;
use GFPDF\Helper\Helper_Notices;
use GFPDF\Helper\Helper_Pdf_Queue;
use GFPDF\Statics\Deprecation;
use GFPDF_Vendor\Psr\Log\LoggerInterface;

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
 * Class Model_Uninstall
 *
 * @package GFPDF\Model
 *
 * @since   6.0
 */
class Model_Uninstall extends Helper_Abstract_Model {

	/**
	 * @var Helper_Form
	 *
	 * @since 6.0
	 */
	protected $gform;

	/**
	 * @var LoggerInterface
	 *
	 * @since 6.0
	 */
	protected $log;

	/**
	 * @var Helper_Data
	 *
	 * @since 6.0
	 */
	protected $data;

	/**
	 * @var Helper_Misc
	 *
	 * @since 6.0
	 */
	protected $misc;

	/**
	 * @var Helper_Notices
	 *
	 * @since 6.0
	 */
	protected $notices;

	/**
	 * @var Helper_Pdf_Queue
	 *
	 * @since 6.0
	 */
	protected $queue;

	public function __construct( Helper_Abstract_Form $gform, LoggerInterface $log, Helper_Data $data, Helper_Misc $misc, Helper_Notices $notices, Helper_Pdf_Queue $queue ) {

		/* Assign our internal variables */
		$this->gform   = $gform;
		$this->log     = $log;
		$this->data    = $data;
		$this->misc    = $misc;
		$this->notices = $notices;
		$this->queue   = $queue;
	}

	/**
	 * The Gravity PDF Uninstaller
	 *
	 * @since 6.0
	 */
	public function uninstall_plugin() {
		do_action( 'gfpdf_pre_uninstall_plugin' );

		/* Clean up database */
		if ( is_multisite() ) {
			$sites           = get_sites();
			$current_site_id = get_current_blog_id();

			foreach ( $sites as $site ) {
				$site = (array) $site; /* Back-compat: ensure the new site object introduced in 4.6 gets converted back to an array */
				switch_to_blog( $site['blog_id'] );

				$this->remove_plugin_transients();
				$this->remove_plugin_options();
				$this->remove_plugin_form_settings();
			}

			switch_to_blog( $current_site_id );

			$this->remove_plugin_network_options();
		} else {
			$this->remove_plugin_transients();
			$this->remove_plugin_options();
			$this->remove_plugin_form_settings();
		}

		$this->remove_font_state();

		/* Removes background processes */
		$this->queue->clear_scheduled_events();
		wp_clear_scheduled_hook( Model_Font_Downloader::SYNC_EVENT );
		wp_clear_scheduled_hook( Model_Font_Downloader::CLEANUP_EVENT );

		$this->queue->clear_queue( true );
		$this->queue->unlock_process();

		/* Remove folder structure and deactivate */
		$this->remove_folder_structure();

		do_action( 'gfpdf_post_uninstall_plugin' );

		/* Run addon uninstaller (if any) and deactivate addon */
		$plugins_to_deactivate = [];
		foreach ( $this->data->addon as $addon ) {
			$plugins_to_deactivate[] = plugin_basename( $addon->get_main_plugin_file() );

			if ( $addon instanceof Helper_Interface_Extension_Uninstaller ) {
				$addon->uninstall();
			}
		}

		/* add core plugin to deactivation list and deactivate all Gravity PDF plugins */
		$plugins_to_deactivate[] = PDF_PLUGIN_BASENAME;

		$this->deactivate_plugin( $plugins_to_deactivate );
	}

	/**
	 * Cleanup temporary data
	 *
	 * @since 6.15.0
	 */
	public function remove_plugin_transients() {
		global $wpdb;

		/* Every user's failed settings save, and the pre-6.18 site-wide one, deleted one by one so WordPress drops its cached copies */
		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
		$keys = $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_gfpdf_settings_user_data' ) . '%' )
		);

		foreach ( $keys as $key ) {
			delete_transient( substr( $key, strlen( '_transient_' ) ) );
		}

		delete_transient( Model_Font_Downloader::SYNC_REMAINING );

		$templates = \GPDFAPI::get_templates_class();
		$templates->flush_template_transient_cache();
	}

	/**
	 * Remove the font state every site shares: the failed and wanted downloads and their back-offs, the language
	 * fonts and the 6.19 cleanup's progress
	 *
	 * @since 6.19.0
	 */
	public function remove_font_state(): void {
		delete_network_option( get_main_network_id(), Model_Font_Downloader::FAILURES );
		delete_network_option( get_main_network_id(), Model_Font_Downloader::CLEANUP );
		delete_network_option( get_main_network_id(), Model_Font_Downloader::WANTED );
		delete_site_transient( Model_Font_Sources::LANGUAGE_FONT_KEYS );

		$font_sources = \GPDFAPI::get_mvc_class( 'Model_Font_Sources' );
		if ( ! $font_sources instanceof Model_Font_Sources ) {
			return;
		}

		/* Only the manifest's files are downloaded, so only they back off */
		foreach ( array_keys( $font_sources->get_manifest() ) as $file ) {
			delete_site_transient( Model_Font_Downloader::back_off_key( (string) $file ) );
		}
	}

	/**
	 * Remove and options stored in the database
	 *
	 * @since 6.0
	 */
	public function remove_plugin_options() {
		delete_option( 'gfpdf_is_installed' );
		delete_option( 'gfpdf_current_version' );
		delete_option( 'gfpdf_settings' );
		delete_option( Model_Install::UNWRITABLE_FOLDERS );
		delete_option( Model_Required_Fonts::FONT_PDFS );
		delete_option( 'gfpdf_cache_generation' );
		delete_option( 'gfpdf_cache_form_generation' );
		delete_option( Model_Pdf_Cache::SWEEP_STATE_OPTION );
		delete_option( Model_Pdf_Cache::PURGE_REQUEST_OPTION );
		delete_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS ); /* A Multisite keeps it in sitemeta */
		Deprecation::delete_stored_data();

		/* Remove license API data. Deleting one by one, not with a raw DELETE, lets WordPress drop its cached copies */
		global $wpdb;

		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
		$keys = $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( 'gpdf_sl_' ) . '%' )
		);

		foreach ( $keys as $key ) {
			delete_option( $key );
		}
	}

	/**
	 * Remove the network options stored in sitemeta on a Multisite: license package caches and the rich text merge
	 * tags flag.
	 *
	 * Every extension keeps its own license cache entry (see EDD_SL_Plugin_Updater::get_network_cache_key()), but all
	 * are network-scoped rather than per-site, so one pass clears them, and the flag's exact key, without walking the
	 * site list.
	 *
	 * @since 6.16.0
	 */
	public function remove_plugin_network_options() {
		global $wpdb;

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );

		/* delete_network_option() rather than delete_site_option(), which would narrow the sweep to the current
		   network and strand rows belonging to the others sharing this sitemeta table */
		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT site_id, meta_key FROM $wpdb->sitemeta WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key = %s",
				$wpdb->esc_like( 'gpdf_sl_net_' ) . '%',
				$wpdb->esc_like( Model_Required_Fonts::SITE_FONTS_PREFIX ) . '%',
				$wpdb->esc_like( Model_Custom_Fonts::SITE_FONTS_PREFIX ) . '%',
				Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS
			)
		);

		foreach ( $rows as $row ) {
			delete_network_option( $row->site_id, $row->meta_key );
		}
	}

	/**
	 * Remove all PDF form settings for each form
	 *
	 * @since 6.0
	 */
	public function remove_plugin_form_settings() {
		foreach ( $this->gform->get_forms() as $form ) {
			/* only update forms which have a PDF configuration */
			if ( ! isset( $form['gfpdf_form_settings'] ) ) {
				continue;
			}

			unset( $form['gfpdf_form_settings'] );

			if ( $this->gform->update_form( $form ) !== true ) {
				$this->log->error(
					'Cannot Remove PDF Settings from Form.',
					[
						'form_id' => $form['id'],
					]
				);

				/* translators: %s: form ID and title */
				$this->notices->add_error( sprintf( esc_html__( 'There was a problem removing the Gravity Form "%s" PDF configuration. Try delete manually.', 'gravity-pdf' ), $form['id'] . ': ' . $form['title'] ) );
			}
		}
	}

	/**
	 * Remove our PDF directory structure
	 *
	 * @since 6.0
	 */
	public function remove_folder_structure() {

		$paths = apply_filters(
			'gfpdf_uninstall_path',
			[
				$this->data->template_font_location,
				$this->data->template_tmp_location,
				$this->data->template_location,
			]
		);

		foreach ( $paths as $dir ) {
			if ( is_dir( $dir ) ) {
				$results = $this->misc->rmdir( $dir );

				if ( ! $results || is_wp_error( $results ) ) {
					$this->log->error(
						'Cannot Remove Folder Structure.',
						[
							'WP_Error_Message' => is_wp_error( $results ) ? $results->get_error_message() : '',
							'WP_Error_Code'    => is_wp_error( $results ) ? $results->get_error_code() : '',
							'dir'              => $dir,
						]
					);

					/* translators: %s: directory path wrapped in <code> tags */
					$this->notices->add_error( sprintf( esc_html__( 'There was a problem removing the %s directory. Clean up manually via (S)FTP.', 'gravity-pdf' ), '<code>' . $this->misc->relative_path( $dir ) . '</code>' ) );
				}
			}
		}
	}

	/**
	 * Deactivate plugin
	 *
	 * @param string|array $basename
	 *
	 * @since 6.0
	 * @since 6.15.0 Added $basename argument
	 */
	public function deactivate_plugin( $basename = '' ) {
		if ( empty( $basename ) ) {
			$basename = PDF_PLUGIN_BASENAME;
		}

		if ( ! is_array( $basename ) ) {
			$basename = [ $basename ];
		}

		foreach ( $basename as $plugin ) {
			/* Normal site deactivation */
			if ( ! is_multisite() ) {
				deactivate_plugins( $plugin );
			}

			/* Multisite Network plugin deactivation */
			if ( is_plugin_active_for_network( $plugin ) ) {
				deactivate_plugins( $plugin, false, true );
			}
		}

		if ( ! is_multisite() ) {
			return;
		}

		/* Individual multisite deactivation */
		$sites           = get_sites();
		$current_site_id = get_current_blog_id();

		foreach ( $sites as $site ) {
			$site = (array) $site;
			switch_to_blog( $site['blog_id'] );

			foreach ( $basename as $plugin ) {
				deactivate_plugins( $plugin );
			}
		}

		switch_to_blog( $current_site_id );
	}
}
