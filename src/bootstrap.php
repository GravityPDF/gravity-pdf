<?php

namespace GFPDF;

use GFCommon;
use GFForms;
use GFPDF\Helper\Helper_Data;
use GFPDF\Helper\Helper_Form;
use GFPDF\Helper\Helper_Misc;
use GFPDF\Helper\Helper_Notices;
use GFPDF\Helper\Helper_Options_Fields;
use GFPDF\Helper\Helper_Singleton;
use GFPDF\Helper\Helper_Templates;
use GFPDF\Helper\Helper_Trait_Removed_Methods;
use GFPDF_Major_Compatibility_Checks;
use Gravity_Forms\Gravity_Forms\Async\GF_Background_Process;
use GFPDF_Vendor\Psr\Log\LoggerInterface;

/*
 * Bootstrap / Router Class
 * The bootstrap is loaded on WordPress 'plugins_loaded' functionality
 */

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/* Exit if accessed directly */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Load dependencies
 */
require_once __DIR__ . '/autoload.php';

/**
 * @since 4.0
 */
class Router implements Helper\Helper_Interface_Actions, Helper\Helper_Interface_Filters {

	use Helper_Trait_Removed_Methods;

	/**
	 * @since 6.19.0
	 */
	protected static function get_removed_methods(): array {
		return [ 'load_core_font_handler' => '6.19.0' ];
	}

	/**
	 * Holds our log class
	 *
	 * @var LoggerInterface
	 *
	 * @since 4.0
	 */
	public $log;

	/**
	 * Holds the abstracted Gravity Forms API specific to Gravity PDF
	 *
	 * @var Helper_Form
	 *
	 * @since 4.0
	 */
	public $gform;

	/**
	 * Holds our Helper_Notices object
	 * which we can use to queue up admin messages for the user
	 *
	 * @var Helper_Notices
	 *
	 * @since 4.0
	 */
	public $notices;

	/**
	 * Holds our Helper_Data object
	 * which we can autoload with any data needed
	 *
	 * @var Helper_Data
	 *
	 * @since 4.0
	 */
	public $data;

	/**
	 * Holds our Helper_Abstract_Options / Helper_Options_Fields object
	 * Makes it easy to access global PDF settings and individual form PDF settings
	 *
	 * @var Helper_Options_Fields
	 *
	 * @since 4.0
	 */
	public $options;

	/**
	 * Holds our Helper_Misc object
	 * Makes it easy to access common methods throughout the plugin
	 *
	 * @var Helper_Misc
	 *
	 * @since 4.0
	 */
	public $misc;

	/**
	 * Holds our Helper_Templates object
	 * used to ease access to our PDF templates
	 *
	 * @var Helper_Templates
	 *
	 * @since 4.0
	 */
	public $templates;

	/**
	 * Makes our MVC classes sudo-singletons by allowing easy access to the original objects
	 * through `$singleton->get_class();`
	 *
	 * @var Helper_Singleton
	 *
	 * @since 4.0
	 */
	public $singleton;

	/**
	 * Fired on the `after_setup_theme` action to initialise our plugin
	 *
	 * We do this on this hook instead of plugins_loaded so that users can tap into all our actions and filters
	 * directly from their theme (usually the functions.php file).
	 *
	 * @since 4.0
	 */
	public static function initialise_plugin() {

		global $gfpdf;

		/* Initialise our Router class */
		$gfpdf = new Router();
		$gfpdf->init();
	}

	/**
	 * Setup our plugin functionality
	 * Note: This method runs during the `after_setup_theme` action
	 *
	 * @since 4.0
	 */
	public function init() {

		$logger    = new Helper\Helper_Logger( 'gravity-pdf', 'Gravity PDF' );
		$this->log = $logger->get_logger();

		/* Set up our form object */
		$this->gform = new Helper_Form();

		/* Set up our data access layer */
		$this->data = new Helper_Data();
		$this->data->init();

		/* Set up our misc object */
		$this->misc = new Helper_Misc( $this->log, $this->gform, $this->data );

		/* Set up our notices */
		$this->notices = new Helper_Notices();
		$this->notices->init();

		/* Setup our template helper */
		$this->templates = new Helper_Templates( $this->log, $this->data, $this->gform );

		/* Set up our options object - this is initialised on admin_init but other classes need to access its methods before this */
		$this->options = new Helper_Options_Fields(
			$this->log,
			$this->gform,
			$this->data,
			$this->misc,
			$this->notices,
			$this->templates
		);

		/* Load Background Queue classes */
		if ( version_compare( GFForms::$version, '2.9.7.2', '>=' ) ) {
			if ( ! class_exists( GF_Background_Process::class ) ) {
				require_once GFCommon::get_base_path() . '/includes/async/class-gf-background-process.php';
			}

			if ( ! class_exists( 'GF_Background_Process' ) ) {
				class_alias( GF_Background_Process::class, 'GF_Background_Process', false );
			}
		} else {
			if ( ! class_exists( 'WP_Async_Request' ) ) {
				require_once GFCommon::get_base_path() . '/includes/libraries/wp-async-request.php';
			}

			/* GF 2.5/2.6 only load it on init, after Gravity PDF boots */
			if ( ! class_exists( 'GF_Background_Process' ) ) {
				require_once GFCommon::get_base_path() . '/includes/libraries/gf-background-process.php';
			}
		}

		/* Setup our Singleton object */
		$this->singleton = new Helper_Singleton();

		/* One queue per request: each instance registers its own AJAX, cron and uninstall hooks */
		$this->singleton->add_class( new Helper\Helper_Pdf_Queue( $this->log ) );

		/* Load modules */
		$this->installer();
		$this->upgrade_routine();
		$this->pdf_cache(); /* Before the settings and System Report models, which are given its model */
		$this->gf_settings();
		$this->gf_form_settings();
		$this->rest_api();
		$this->pdf();
		$this->singleton->add_class( new Model\Model_Signed_Url_Trust() ); /* Before the shortcode and merge tag models, which share it */
		$this->shortcodes();
		$this->mergetags();
		$this->actions();
		$this->template_manager();
		$this->load_custom_font_handler();
		$this->load_font_sources();
		$this->load_debug();
		$this->check_system_status();
		$this->export();
		$this->webhooks();
		$this->zapier();

		/*
		 * Run generic actions and filters needed to get the plugin functional
		 * The controllers will set more specific actions / filters as needed
		 */
		$this->add_actions();
		$this->add_filters();

		/*
		 * Trigger action to signify Gravity PDF is now loaded
		 *
		 * See https://docs.gravitypdf.com/developers/actions/gfpdf_fully_loaded for more details about this action
		 */
		do_action( 'gfpdf_fully_loaded', $this );
	}

	/**
	 * Add required plugin actions
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function add_actions() {

		add_action( 'init', [ $this, 'register_assets' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'load_admin_assets' ], 20 );

		/* Cache our Gravity PDF Settings and register our settings fields with the Options API */
		add_action( 'init', [ $this, 'init_settings_api' ], 1 );
		add_action( 'admin_init', [ $this, 'setup_settings_fields' ], 1 );
	}

	/**
	 * Add required plugin filters
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function add_filters() {

		/* Automatically handle GF noconflict mode */
		add_filter( 'gform_noconflict_scripts', [ $this, 'auto_noconflict_scripts' ] );
		add_filter( 'gform_noconflict_styles', [ $this, 'auto_noconflict_styles' ] );

		/* Add quick links on the plugins page */
		add_filter( 'plugin_action_links_' . PDF_PLUGIN_BASENAME, [ $this, 'plugin_action_links' ] );
		add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 2 );

		/* Add class when on Gravity PDF pages */
		add_filter( 'admin_body_class', [ $this, 'add_body_class' ] );
	}

	/**
	 * Show action links on the plugin screen.
	 *
	 * @param mixed $links Plugin Action links
	 *
	 * @return    array
	 *
	 * @since 4.0
	 */
	public function plugin_action_links( $links ) {

		$action_links = [
			'settings' => '<a href="' . esc_url( $this->data->settings_url ) . '" title="' . esc_attr__( 'View Gravity PDF Settings', 'gravity-pdf' ) . '">' . esc_html__( 'Settings', 'gravity-pdf' ) . '</a>',
		];

		return array_merge( $action_links, $links );
	}

	/**
	 * Show row meta on the plugin screen.
	 *
	 * @param mixed $links Plugin Row Meta
	 * @param mixed $file  Plugin Base file
	 *
	 * @return    array
	 *
	 * @since  4.0
	 */
	public function plugin_row_meta( $links, $file ) {

		if ( $file === PDF_PLUGIN_BASENAME ) {
			$row_meta = [
				'docs'           => '<a href="' . esc_url( 'https://docs.gravitypdf.com/users/five-minute-install/' ) . '" title="' . esc_attr__( 'View Gravity PDF Documentation', 'gravity-pdf' ) . '">' . esc_html__( 'Docs', 'gravity-pdf' ) . '</a>',
				'support'        => '<a href="' . esc_url( $this->data->settings_url . '&tab=help' ) . '" title="' . esc_attr__( 'Get Help and Support', 'gravity-pdf' ) . '">' . esc_html__( 'Support', 'gravity-pdf' ) . '</a>',
				'extension-shop' => '<a href="' . esc_url( 'https://gravitypdf.com/store/#extensions' ) . '" title="' . esc_attr__( 'View Gravity PDF Extensions Shop', 'gravity-pdf' ) . '">' . esc_html__( 'Extensions', 'gravity-pdf' ) . '</a>',
				'template-shop'  => '<a href="' . esc_url( 'https://gravitypdf.com/store/#templates' ) . '" title="' . esc_attr__( 'View Gravity PDF Template Shop', 'gravity-pdf' ) . '">' . esc_html__( 'Templates', 'gravity-pdf' ) . '</a>',
			];

			return array_merge( $links, $row_meta );
		}

		return (array) $links;
	}

	/**
	 * If on a Gravity Form page add a new class
	 *
	 * @param array $classes
	 *
	 * @return string
	 * @since 4.0
	 *
	 */
	public function add_body_class( $classes ) {

		if ( $this->misc->is_gfpdf_page() ) {
			$classes .= ' gfpdf-page';
		}

		return $classes;
	}

	/**
	 * Register all css and js which can be enqueued when needed
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function register_assets() {
		$this->register_styles();
		$this->register_scripts();
	}

	/**
	 * Register requrired CSS
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	private function register_styles() {
		$version = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? time() : PDF_EXTENDED_VERSION;

		wp_register_style( 'gfpdf_css_styles', PDF_PLUGIN_URL . 'build/assets/app.bundle.css', [ 'wp-color-picker', 'wp-jquery-ui-dialog' ], $version );
		wp_register_style( 'gfpdf_css_system_report', PDF_PLUGIN_URL . 'build/assets/gfpdf-system-report.css', [], $version );
	}

	/**
	 * Register requrired JS
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	private function register_scripts() {
		$version = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? time() : PDF_EXTENDED_VERSION;
		$args    = [ 'strategy' => 'defer' ];

		$pdf_settings_dependencies = [
			'jquery-ui-tooltip',
			'gform_forms',
			'gform_form_admin',
			'gform_selectwoo',
			'jquery-color',
			'wp-color-picker',
		];

		wp_register_script( 'gfpdf_js_settings', PDF_PLUGIN_URL . 'build/assets/admin.min.js', $pdf_settings_dependencies, $version, $args );

		/* add hot reloading in development */
		$asset               = file_exists( PDF_PLUGIN_DIR . 'build/assets/app.bundle.min.asset.php' )
			? require PDF_PLUGIN_DIR . 'build/assets/app.bundle.min.asset.php'
			: [ 'dependencies' => [ 'jquery' ] ];
		$bundle_dependencies = $asset['dependencies'] ?? [];

		wp_register_script( 'gfpdf_js_entrypoint', PDF_PLUGIN_URL . 'build/assets/app.bundle.min.js', $bundle_dependencies, $version, $args );
		wp_register_script( 'gfpdf_js_entries', PDF_PLUGIN_URL . 'build/assets/gfpdf-entries.min.js', [ 'jquery' ], $version, $args );
		wp_register_script( 'gfpdf_js_system_report', PDF_PLUGIN_URL . 'build/assets/gfpdf-system-report.min.js', [], $version, $args );
	}

	/**
	 * Load any assets that are needed
	 *
	 * @return void
	 * @since 4.0.4
	 *
	 */
	public function load_admin_assets() {

		if ( $this->misc->is_gfpdf_page() ) {
			/*
			 * If present, remove elementor scripts which are causing JS errors
			 * @see https://github.com/GravityPDF/gravity-pdf/issues/844
			 */
			wp_dequeue_script( 'elementor-admin' );

			/* load styles */
			wp_enqueue_style( 'gfpdf_css_styles' );

			/* load scripts */
			wp_enqueue_script( 'gfpdf_js_settings' );

			/* add media uploader */
			wp_enqueue_media();
			wp_enqueue_script( 'gfpdf_js_entrypoint' );

			/* Load TinyMCE styles */
			add_filter( 'tiny_mce_before_init', [ $this, 'tinymce_styles' ] );

			/* Localise admin script */
			$data = $this->data->get_localised_script_data( $this->options, $this->gform, $this->templates );

			wp_localize_script( 'gfpdf_js_entrypoint', 'GFPDF', $data );
			wp_localize_script( 'gfpdf_js_settings', 'GFPDF', $data );
		}

		if ( rgget( 'page' ) === 'gf_entries' ) {
			wp_enqueue_script( 'gfpdf_js_entries' );
			wp_enqueue_style( 'gfpdf_css_styles' );
		}

		wp_enqueue_style( 'gfpdf_css_admin_styles' );
	}

	/**
	 * Insert our own styles into the TinyMCE editor
	 *
	 * @param array $mce_init
	 *
	 * @return array
	 *
	 * @since 4.4
	 */
	public function tinymce_styles( $mce_init ) {
		$style                     = "body#tinymce { max-width: 100%; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, 'Helvetica Neue', sans-serif;}";
		$mce_init['content_style'] = ( isset( $mce_init['content_style'] ) ) ? $mce_init['content_style'] . ' ' . $style : $style;

		return $mce_init;
	}

	/**
	 * Auto no-conflict any preloaded scripts that begin with 'gfpdf_'
	 *
	 * @param array $items The current list of no-conflict scripts
	 *
	 * @return array
	 * @since 4.0
	 *
	 */
	public function auto_noconflict_scripts( $items ) {

		$wp_scripts = wp_scripts();

		/**
		 * Set defaults we will allow to load on GF pages which are needed for Gravity PDF
		 * If any Gravity PDF modules requires WordPress-specific JS files you should add them to this list
		 */
		$default_scripts = [
			'editor',
			'word-count',
			'quicktags',
			'media-upload',
			'wplink',
			'media-editor',
			'media-models',
			'media-views',
			'media-audiovideo',
			'plupload',
			'plupload-flash',
			'plupload-html4',
			'plupload-html5',
			'plupload-silverlight',
			'wp-plupload',
			'gform_placeholder',
			'jquery-ui-autocomplete',
			'gform_selectwoo',
		];

		foreach ( $wp_scripts->queue as $object ) {
			if ( substr( $object, 0, 8 ) === 'gfpdf_js' ) {
				$items[] = $object;
			}
		}

		if ( $this->misc->is_gfpdf_page() ) {
			$items = array_merge( $default_scripts, $items );
		}

		/* See https://docs.gravitypdf.com/developers/filters/gfpdf_gf_noconflict_scripts for more details about this filter */

		return apply_filters( 'gfpdf_gf_noconflict_scripts', $items );
	}

	/**
	 * Auto no-conflict any preloaded styles that begin with 'gfpdf_'
	 *
	 * @param array $items The current list of no-conflict styles
	 *
	 * @return array
	 * @since 4.0
	 *
	 */
	public function auto_noconflict_styles( $items ) {

		$wp_styles = wp_styles();

		/**
		 * Set defaults we will allow to load on GF pages which are needed for Gravity PDF
		 * If any Gravity PDF modules requires WordPress-specific CSS files you should add them to this list
		 */
		$default_styles = [
			'editor-buttons',
			'media-views',
			'buttons',
		];

		foreach ( $wp_styles->queue as $object ) {
			if ( substr( $object, 0, 9 ) === 'gfpdf_css' ) {
				$items[] = $object;
			}
		}

		if ( $this->misc->is_gfpdf_page() ) {
			$items = array_merge( $default_styles, $items );
		}

		/* See https://docs.gravitypdf.com/developers/filters/gfpdf_gf_noconflict_styles for more details about this filter */

		return apply_filters( 'gfpdf_gf_noconflict_styles', $items );
	}

	/**
	 * Bootstrap our settings API for use
	 *
	 * @return void
	 *
	 * @return 4.0
	 */
	public function init_settings_api() {
		/* load our options API */
		$this->options->init();

		/*
		 * Async PDFs are conditionally loaded based of a global setting,
		 * so required to load after the settings have been loaded
		 */
		$this->async_pdfs();
	}

	/**
	 * Register our admin settings
	 *
	 * @return void
	 *
	 * @return 4.0
	 */
	public function setup_settings_fields() {
		global $pagenow;

		if ( $this->misc->is_gfpdf_page() || $pagenow === 'options.php' ) {
			/* register our options settings */
			$this->options->register_settings( $this->options->get_registered_fields() );
			$this->add_admin_messages();
		}
	}

	/**
	 * Loads our Gravity PDF installer classes
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function installer() {
		$uninstaller = Controller\Controller_Uninstaller::get_instance();
		$uninstaller->init();
		$this->singleton->add_class( $uninstaller );

		$model = new Model\Model_Install( $this->log, $this->data, $this->misc, $this->notices, $uninstaller->model );
		$class = new Controller\Controller_Install( $model, $this->gform, $this->log, $this->notices, $this->data, $this->misc );
		$class->init();

		/* set up required data */
		$class->setup_defaults();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
	}

	/**
	 * @since 6.0
	 */
	public function upgrade_routine(): void {
		$class = new Controller\Controller_Upgrade_Routines( $this->options, $this->data, $this->misc );
		$class->init();

		$this->singleton->add_class( $class );
	}

	/**
	 * Include Settings Page functionality
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function gf_settings() {

		$model = new Model\Model_Settings(
			$this->gform,
			$this->log,
			$this->notices,
			$this->options,
			$this->data,
			$this->misc,
			$this->templates,
			$this->singleton->get_class( 'Model_Pdf_Cache' )
		);

		$view = new View\View_Settings(
			[],
			$this->gform,
			$this->log,
			$this->options,
			$this->data,
			$this->misc,
			$this->templates
		);

		$class = new Controller\Controller_Settings( $model, $view, $this->gform, $this->log, $this->notices, $this->data, $this->misc );
		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $view );
	}

	/**
	 * Include Form Settings (PDF) functionality
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function gf_form_settings() {

		$model = new Model\Model_Form_Settings(
			$this->gform,
			$this->log,
			$this->data,
			$this->options,
			$this->misc,
			$this->notices,
			$this->templates
		);

		$view = new View\View_Form_Settings( [] );

		$class = new Controller\Controller_Form_Settings(
			$model,
			$view,
			$this->data,
			$this->options,
			$this->misc,
			$this->gform
		);

		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $view );
	}

	/**
	 * Register Rest API
	 *
	 * @since 7.0
	 */
	public function rest_api() {
		$form_setting_controller = new Rest\Rest_Form_Settings( $this->options, $this->gform, $this->misc, $this->templates );
		$form_setting_controller->init();

		$download_pdf_controller = new Rest\Rest_Download_Pdf( $this->gform, new Helper\Helper_Url_Signer( $this->options ) );
		$download_pdf_controller->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $form_setting_controller );
		$this->singleton->add_class( $download_pdf_controller );

		/* Log any errors for PDF endpoints */
		$rest_request_after_callback = function ( $response, $handle, $request ) {
			if ( is_wp_error( $response ) && strpos( $request->get_route(), '/gravity-pdf' ) === 0 ) {
				$this->log->error(
					'The REST API request generated an error: ' . $request->get_route(),
					[
						'message' => $response->get_error_message(),
						'code'    => $response->get_error_code(),
						'method'  => $request->get_method(),
						'params'  => $request->get_params(),
					]
				);
			}

			return $response;
		};

		add_filter( 'rest_request_after_callbacks', $rest_request_after_callback, 10, 3 );
	}

	/**
	 * Include PDF Display functionality
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function pdf() {

		$async_notifications = new Helper\Helper_Async_Notifications();
		$async_notifications->init();

		$model = new Model\Model_PDF(
			$this->gform,
			$this->log,
			$this->options,
			$this->data,
			$this->misc,
			$this->notices,
			$this->templates,
			new Helper\Helper_Url_Signer( $this->options ),
			$async_notifications
		);

		$view = new View\View_PDF(
			[],
			$this->gform,
			$this->log,
			$this->options,
			$this->data,
			$this->misc,
			$this->templates
		);

		$class = new Controller\Controller_PDF( $model, $view, $this->gform, $this->log, $this->misc );
		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $view );
		$this->singleton->add_class( $async_notifications );
	}

	/**
	 * Purge and sweep the PDF cache
	 *
	 * @return void
	 *
	 * @since 7.0
	 */
	public function pdf_cache() {
		$model = new Model\Model_Pdf_Cache( $this->log, $this->data, $this->misc );

		$class = new Controller\Controller_Pdf_Cache( $model );
		$class->init();

		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
	}

	/**
	 * Include PDF Shortcodes functionality
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function shortcodes() {

		$model = new Model\Model_Shortcodes( $this->gform, $this->log, $this->options, $this->misc, new Helper\Helper_Url_Signer( $this->options ) );
		$view  = new View\View_Shortcodes( [] );

		$class = new Controller\Controller_Shortcodes( $model, $view, $this->log );
		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $view );
	}

	/**
	 * Include PDF Mergetag functionality
	 *
	 * @return void
	 * @since 4.1
	 *
	 */
	public function mergetags() {

		$model = new Model\Model_Mergetags( $this->options, $this->singleton->get_class( 'Model_PDF' ), $this->log, $this->misc, new Helper\Helper_Url_Signer( $this->options ) );

		$class = new Controller\Controller_Mergetags( $model );
		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
	}

	/**
	 * Include one-time actions functionality
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function actions() {

		$model = new Model\Model_Actions( $this->data, $this->options, $this->notices );
		$view  = new View\View_Actions( [] );

		$class = new Controller\Controller_Actions( $model, $view, $this->gform, $this->log, $this->notices );
		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $view );
	}

	/**
	 * Include template manager functionality
	 *
	 * @return void
	 * @since 4.0
	 *
	 */
	public function template_manager() {

		$model = new Model\Model_Templates( $this->templates, $this->log, $this->data, $this->misc, $this->gform );

		$class = new Controller\Controller_Templates( $model );
		$class->init();

		/* Add to our singleton controller */
		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
	}

	/**
	 * Initialise our custom font handler
	 * @since 5.0
	 *
	 */
	public function load_custom_font_handler(): void {
		/* Shared with Model_Required_Fonts, so the font sync's read-ahead serves both */
		$site_options = new Model\Model_Site_Options( $this->log );
		$model        = new Model\Model_Custom_Fonts( $this->options, $site_options );
		$class        = new Controller\Controller_Custom_Fonts( $model, $this->log, $this->gform, $this->data->template_font_location );
		$class->init();

		$this->singleton->add_class( $site_options );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $class );
	}

	/**
	 * Register the fonts Gravity PDF provides, and their downloader
	 *
	 * @since 6.19.0
	 */
	public function load_font_sources(): void {
		$model = new Model\Model_Font_Sources( $this->data, $this->singleton->get_class( 'Model_Custom_Fonts' ), $this->log );
		$class = new Controller\Controller_Font_Sources( $model );
		$class->init();

		$this->singleton->add_class( $model );
		$this->singleton->add_class( $class );

		$site_options   = $this->singleton->get_class( 'Model_Site_Options' );
		$required_fonts = new Model\Model_Required_Fonts( $model, $this->options, $this->log, $site_options instanceof Model\Model_Site_Options ? $site_options : null );
		$downloader     = new Model\Model_Font_Downloader( $model, $this->data, $this->options, $this->misc, $this->log, $required_fonts );
		$class          = new Controller\Controller_Font_Downloader( $downloader, $required_fonts );
		$class->init();

		$this->singleton->add_class( $downloader );
		$this->singleton->add_class( $required_fonts );
		$this->singleton->add_class( $class );
	}

	/**
	 * Initialise our debug code
	 *
	 * @return void
	 * @since 5.1
	 *
	 */
	public function load_debug() {
		$class = new Controller\Controller_Debug( $this->data, $this->options, $this->templates );

		$class->init();

		$this->singleton->add_class( $class );
	}

	/**
	 * Initialise our system status code
	 *
	 * @return void
	 * @since 5.3
	 *
	 */
	public function check_system_status() {
		$view  = new View\View_System_Report();
		$model = new Model\Model_System_Report(
			$this->options,
			$this->data,
			$this->log,
			$this->misc,
			new GFPDF_Major_Compatibility_Checks(),
			$this->templates,
			$this->singleton->get_class( 'Model_Pdf_Cache' ),
			$this->singleton->get_class( 'Model_Required_Fonts' ),
			$this->singleton->get_class( 'Model_Font_Sources' ),
			$this->singleton->get_class( 'Model_Font_Downloader' )
		);
		$class = new Controller\Controller_System_Report( $model, $view, $this->gform );
		$class->init();

		$this->singleton->add_class( $class );
		$this->singleton->add_class( $model );
		$this->singleton->add_class( $view );
	}

	/**
	 * @since 6.0
	 */
	public function export(): void {
		$class = new Controller\Controller_Export_Entries( $this->singleton->get_class( 'Model_Shortcodes' ) );
		$class->init();

		$this->singleton->add_class( $class );
	}

	/**
	 * @since 6.0
	 */
	public function webhooks(): void {
		$class = new Controller\Controller_Webhooks();
		$class->init();

		$this->singleton->add_class( $class );
	}

	/**
	 * @since 6.3
	 */
	public function zapier(): void {
		$class = new Controller\Controller_Zapier( $this->singleton->get_class( 'Model_Shortcodes' ) );
		$class->init();

		$this->singleton->add_class( $class );
	}

	/**
	 * Detect any Gravity PDF messages and add to our notice system
	 *
	 * @since 6.0
	 * @since 6.18.0 Only an error shows as an error, matching what fails a settings save
	 */
	public function add_admin_messages() {
		$messages = get_settings_errors( 'gfpdf-notices' );

		foreach ( $messages as $message ) {
			if ( $message['type'] === 'error' ) {
				$this->notices->add_error( $message['message'] );
			} else {
				/* A warning or info keeps its colour, anything else shows as a success */
				$class = in_array( $message['type'], [ 'warning', 'info' ], true ) ? 'notice-' . $message['type'] : '';
				$this->notices->add_notice( $message['message'], $class );
			}
		}
	}

	/**
	 * Initialise our background PDF processing handler
	 *
	 * @return void
	 * @since 5.0
	 *
	 */
	public function async_pdfs() {
		$queue     = $this->singleton->get_class( 'Helper_Pdf_Queue' );
		$model_pdf = $this->singleton->get_class( 'Model_PDF' );
		$class     = new Controller\Controller_Pdf_Queue( $queue, $model_pdf, $this->log, $this->gform );

		if ( $this->options->get_option( 'background_processing', 'No' ) === 'Yes' ) {
			$class->init();
		}

		$this->singleton->add_class( $class );

		/**
		 * Clear out any items in the queue when the feature is toggled on/off
		 *
		 * Needs to be outside the controller class so it works when the feature is toggled on and off.
		 *
		 * @param array $old_value The saved settings before the update
		 * @param array $new_value The saved settings after the update
		 *
		 * @since 6.12.6
		 * @since 6.18.0 Runs once the settings are saved, so a save that fails validation keeps the queue
		 */
		$clear_queue_on_toggle = function ( $old_value, $new_value ) use ( $queue ) {
			$was_enabled = ( $old_value['background_processing'] ?? '' ) === 'Yes';
			$is_enabled  = ( $new_value['background_processing'] ?? '' ) === 'Yes';

			if ( $was_enabled !== $is_enabled ) {
				$queue->clear_queue();
			}
		};

		add_action( 'update_option_gfpdf_settings', $clear_queue_on_toggle, 10, 2 );
	}

	/**
	 * Backwards compatibility with our early v3 templates
	 *
	 * @param $form_id
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function get_config_data( $form_id ) {
		return $this->get_default_config_data( $form_id );
	}

	/**
	 * Add backwards compatibility with v3.x.x default PDF template files
	 * This function will now pull the PDF configuration details from our query variables / or our backwards compatible URL params method
	 *
	 * @param integer $form_id The Gravity Form ID
	 *
	 * @return array The matched configuration being requested
	 *
	 * @since 4.0
	 */
	public function get_default_config_data( $form_id ) {

		$pid = isset( $GLOBALS['wp']->query_vars['pid'] ) ? $GLOBALS['wp']->query_vars['pid'] : '';

		$settings = $this->options->get_pdf( $form_id, $pid );

		if ( is_wp_error( $settings ) ) {

			$this->log->error(
				'Invalid PDF Settings.',
				[
					'form_id'          => $form_id,
					'pid'              => $pid,
					'WP_Error_Message' => $settings->get_error_message(),
					'WP_Error_Code'    => $settings->get_error_code(),
				]
			);

			/* Reset the settings so it forces everything to false */
			$settings = [];
		}

		return [
			'empty_field'     => ( $settings['show_empty'] ?? '' ) === 'Yes',
			'html_field'      => ( $settings['show_html'] ?? '' ) === 'Yes',
			'page_names'      => ( $settings['show_page_names'] ?? '' ) === 'Yes',
			'section_content' => ( $settings['show_section_content'] ?? '' ) === 'Yes',
		];
	}
}


/**
 * Execute our bootstrap class
 *
 * We were forced to forgo initialising the plugin using an anonymous function call due to
 * our AJAX calls in our unit testing suite failing (boo)
 */
add_action( 'after_setup_theme', '\GFPDF\Router::initialise_plugin' );
