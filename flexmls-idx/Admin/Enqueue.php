<?php
namespace FlexMLS\Admin;

defined( 'ABSPATH' ) or die( 'This plugin requires WordPress' );

class Enqueue {

	/**
	 * Script handles for our plugin's own minified assets (add data-no-minify="1" to avoid double minification).
	 *
	 * @var string[]
	 */
	private static $no_minify_script_handles = array(
		'flexmls_admin_script',
		'fmc_connect',
		'fmc_portal',
		'fmc_flexmls_map',
		'chart-umd-js',
		'chartjs-adapter-date-fns-bundle',
		'chartkick-js',
	);

	/**
	 * Style handles for our plugin's own minified assets (add data-no-minify="1" to avoid double minification).
	 *
	 * @var string[]
	 */
	private static $no_minify_style_handles = array(
		'fmc_connect',
		'fmc_connect_frontend',
	);

	static function admin_enqueue_scripts( $hook ){
        $options = get_option( 'fmc_settings' );
		$hooked_pages = array(
			'settings_page_flexmls_connect', // Remove with old options page
			'flexmls-idx_page_fmc_admin_neighborhood',
			'flexmls-idx_page_fmc_admin_settings',
			'post.php',
			'post-new.php',
			'toplevel_page_fmc_admin_intro',
			'widgets.php',
			'customize.php',
			'site-editor.php',
		);
		if( !in_array( $hook, $hooked_pages, true ) ){
			return;
		}
		wp_enqueue_script( 'jquery-ui-core' );
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'fmc_jquery_ui', 'https://ajax.googleapis.com/ajax/libs/jqueryui/1.11.3/themes/ui-lightness/jquery-ui.min.css' );
        if(!isset( $options['select2_turn_off']))
            $options['select2_turn_off'] = 0;

		if($options['select2_turn_off'] !== "admin" && $options['select2_turn_off'] !== "all") {
            // Full build includes compat modules (e.g. dropdownCss) required by admin_idx_link_select.js
            wp_enqueue_script( 'select2-4.0.5', '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.5/js/select2.full.min.js', array( 'jquery' ), '4.0.5-full', false );
            wp_enqueue_style('select2-4.0.5', '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.5/css/select2.min.css', array(), '4.0.5-full' );
        }

		$version = ( defined( 'FMC_DEV' ) && FMC_DEV ) ? false : FMC_PLUGIN_VERSION;

		// wp-color-picker-alpha 3.x relies on core wp-color-picker + wp.i18n (not wpColorPickerL10n).
		$flexmls_admin_deps = array( 'jquery', 'wp-color-picker', 'wp-i18n' );
		if ( $options['select2_turn_off'] !== 'admin' && $options['select2_turn_off'] !== 'all' ) {
			$flexmls_admin_deps[] = 'select2-4.0.5';
		}

		$admin_js_path = dirname( __FILE__ ) . '/../assets/js/admin.js';
		$admin_js_version = ( defined( 'FMC_DEV' ) && FMC_DEV ) ? false : ( file_exists( $admin_js_path ) ? filemtime( $admin_js_path ) : $version );
		wp_register_script( 'flexmls_admin_script', plugins_url( 'assets/js/admin.js', dirname( __FILE__ ) ),
			$flexmls_admin_deps, $admin_js_version );

		wp_enqueue_script('flexmls_admin_script');

		wp_localize_script(
			'flexmls_admin_script',
			'flexmlsIdxLinksSelect',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'fmc_ajax' ),
				'action'  => 'flexmls_idx_links_select2',
				'enabled' => \flexmlsConnect::idx_links_select2_enabled() ? 1 : 0,
			)
		);

		wp_localize_script(
			'flexmls_admin_script',
			'flexmlsOfficeAgentsSelect',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'fmc_ajax' ),
				'action'  => 'flexmls_office_agents_select2',
				'enabled' => \flexmlsConnect::office_agents_select2_enabled() ? 1 : 0,
			)
		);

		/*---------*/

		wp_enqueue_style( 'fmc_connect', plugins_url( 'assets/css/style_admin.css', dirname( __FILE__ ) ), array(), $version );

		// WordPress about.css sets .about-wrap .notice { display: none } — Credentials lives inside .about-wrap.
		if ( 'toplevel_page_fmc_admin_intro' === $hook ) {
			wp_add_inline_style(
				'fmc_connect',
				'.about-flexmls .flexmls-idx-admin-notice{box-sizing:border-box;margin:12px 0 15px;padding:1px 12px;background:#fff;border:1px solid #c3c4c7;border-left-width:4px;box-shadow:0 1px 1px rgba(0,0,0,.04);}'
				. '.about-flexmls .flexmls-idx-admin-notice p{margin:.65em 0;padding:2px;line-height:1.5;}'
				. '.about-flexmls .flexmls-idx-admin-notice--warning{border-left-color:#dba617;}'
				. '.about-flexmls .flexmls-idx-admin-notice--error{border-left-color:#d63638;}'
				. '.about-flexmls .flexmls-idx-admin-notice--success{border-left-color:#00a32a;}'
			);
		}

		wp_enqueue_style( 'fmc_connect_frontend', plugins_url( 'assets/css/style.css', dirname( __FILE__ ) ), array(), $version );

		wp_localize_script( 'fmc_connect', 'fmcAjax', array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'pluginurl' => plugins_url( '', dirname( __FILE__ ) ),
			'nonce' => wp_create_nonce( 'fmc_ajax' ),
		) );

		add_thickbox();
	}

	static function wp_enqueue_scripts(){
		wp_enqueue_script( 'jquery' );
		wp_enqueue_script( 'jquery-ui-dialog' );
		$options = get_option( 'fmc_settings' );

        $chartkickTurnOff = isset($options['chartkick_turn_off']) ? $options['chartkick_turn_off'] : false;

        if( ! $chartkickTurnOff ) {

            wp_enqueue_script(
                'chart-umd-js',
                plugins_url('assets/js/chart.umd.js', dirname(__FILE__)),
                array(),
                FMC_PLUGIN_VERSION,
                false
            );

            wp_enqueue_script(
                'chartjs-adapter-date-fns-bundle',
                plugins_url('assets/js/chartjs-adapter-date-fns.bundle.js', dirname(__FILE__)),
                array('chart-umd-js'),
                FMC_PLUGIN_VERSION,
                false
            );

            wp_enqueue_script(
                'chartkick-js',
                plugins_url('assets/js/chartkick.js', dirname(__FILE__)),
                array('chart-umd-js', 'chartjs-adapter-date-fns-bundle'),
                FMC_PLUGIN_VERSION,
                false
            );
        }

		// Google Maps: enqueue on page load only for search with default_view=map.
		// Search results with default_view=list and listing detail maps load the API when opened or scrolled into view.
		$google_maps_no_enqueue = 0;
		if( isset( $options[ 'google_maps_no_enqueue' ] ) && 1 == $options[ 'google_maps_no_enqueue' ] ){
			$google_maps_no_enqueue = 1;
		}
		$fmc_connect_deps = array( 'jquery' );

    if(!isset( $options[ 'select2_turn_off' ]))
        $options[ 'select2_turn_off' ] = 0;
    if($options['select2_turn_off'] !== "user" && $options['select2_turn_off'] !== "all")  {
        wp_enqueue_script( 'select2-4.0.5', '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.5/js/select2.full.min.js', array( 'jquery' ), '4.0.5-full', true );
        wp_enqueue_style('select2-4.0.5', '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.5/css/select2.min.css', array(), '4.0.5-full' );
    }

		wp_enqueue_script( 'fmc_connect', plugins_url( 'assets/js/main.js', dirname( __FILE__ ) ), $fmc_connect_deps, FMC_PLUGIN_VERSION );
		wp_enqueue_script( 'fmc_portal', plugins_url( 'assets/js/portal.js', dirname( __FILE__ ) ), array( 'jquery', 'fmc_connect' ), FMC_PLUGIN_VERSION );

		wp_enqueue_script( 'fmc_connect_flot_resize', '//cdnjs.cloudflare.com/ajax/libs/flot/4.2.2/jquery.flot.resize.min.js', array( 'jquery' ), FMC_PLUGIN_VERSION, true );

		wp_localize_script( 'fmc_connect', 'fmcAjax', array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'pluginurl' => plugins_url( '', dirname( __FILE__ ) ),
			'nonce' => wp_create_nonce( 'fmc_ajax' ),
		) );

		wp_enqueue_style( 'wp-jquery-ui-dialog' );
		wp_enqueue_style( 'fmc_connect', plugins_url( 'assets/css/style.css', dirname( __FILE__ ) ), array(), FMC_PLUGIN_VERSION );

		// Version 2 listing gallery: Swiper assets only when slider engine is selected.
		$v2_listing_gallery_engine = ( isset( $options['v2_listing_gallery_engine'] ) && in_array( $options['v2_listing_gallery_engine'], array( 'mosaic', 'filmstrip', 'swiper', 'owl' ), true ) )
			? $options['v2_listing_gallery_engine']
			: 'mosaic';
		$search_listing_template_version = isset( $options['search_listing_template_version'] ) ? $options['search_listing_template_version'] : 'v1';
		if ( 'swiper' === $v2_listing_gallery_engine && 'v2' === $search_listing_template_version ) {
			$swiper_js  = dirname( __DIR__ ) . '/assets/js/vendor/swiper-bundle.min.js';
			$swiper_css = dirname( __DIR__ ) . '/assets/css/vendor/swiper-bundle.min.css';
			$swiper_ver = FMC_PLUGIN_VERSION;
			if ( file_exists( $swiper_js ) ) {
				$swiper_ver .= '-' . (string) filemtime( $swiper_js );
			}
			wp_enqueue_style(
				'fmc_swiper',
				plugins_url( 'assets/css/vendor/swiper-bundle.min.css', dirname( __FILE__ ) ),
				array( 'fmc_connect' ),
				file_exists( $swiper_css ) ? ( FMC_PLUGIN_VERSION . '-' . filemtime( $swiper_css ) ) : $swiper_ver
			);
			wp_enqueue_script(
				'fmc_swiper',
				plugins_url( 'assets/js/vendor/swiper-bundle.min.js', dirname( __FILE__ ) ),
				array(),
				$swiper_ver,
				false
			);
		}

	}

	/**
	 * Whether the current request renders a listing detail page or widget.
	 *
	 * @return bool
	 */
	static function page_has_listing_detail() {
		global $fmc_special_page_caught;

		if ( ! empty( $fmc_special_page_caught['type'] ) && 'listing-details' === $fmc_special_page_caught['type'] ) {
			return true;
		}

		if ( is_admin() || wp_doing_ajax() ) {
			return false;
		}

		$post = get_post();
		if ( $post instanceof \WP_Post ) {
			if ( has_shortcode( $post->post_content, 'idx_listing_details' ) ) {
				return true;
			}
			if ( function_exists( 'has_block' ) && has_block( 'flex/listing-details', $post ) ) {
				return true;
			}
		}

		return self::has_active_listing_detail_widget();
	}

	/**
	 * Whether a listing detail widget is assigned to an active sidebar.
	 *
	 * @return bool
	 */
	static function has_active_listing_detail_widget() {
		$sidebars = wp_get_sidebars_widgets();
		if ( ! is_array( $sidebars ) ) {
			return false;
		}

		foreach ( $sidebars as $sidebar_id => $widgets ) {
			if ( 'wp_inactive_widgets' === $sidebar_id || ! is_array( $widgets ) ) {
				continue;
			}
			foreach ( $widgets as $widget_id ) {
				if ( false !== stripos( $widget_id, 'fmclistingdetails' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Maps JavaScript API URL for lazy-load injection.
	 *
	 * @param array|null $options Optional. FMC settings.
	 * @return string
	 */
	static function get_google_maps_api_url( $options = null ) {
		if ( $options === null ) {
			$options = get_option( 'fmc_settings' );
		}
		if ( empty( $options['google_maps_api_key'] ) ) {
			return '';
		}
		return 'https://maps.googleapis.com/maps/api/js?key=' . $options['google_maps_api_key'] . '&libraries=marker&loading=async&callback=fmcGmapsReady';
	}

	/**
	 * Lazy-load config for client-side Maps API injection.
	 *
	 * @param array|null $options Optional. FMC settings.
	 * @return array|null
	 */
	static function get_google_maps_lazy_load_config( $options = null ) {
		if ( $options === null ) {
			$options = get_option( 'fmc_settings' );
		}
		if ( empty( $options['google_maps_api_key'] ) || ! empty( $options['google_maps_no_enqueue'] ) ) {
			return null;
		}
		$maps_url = self::get_google_maps_api_url( $options );
		if ( $maps_url === '' ) {
			return null;
		}
		return array( 'maps_url' => $maps_url );
	}

	/**
	 * Output window.fmcListingDetailMapLazyConfig for listing detail lazy-load.
	 *
	 * @param array|null $options Optional. FMC settings.
	 */
	static function print_listing_detail_map_lazy_config_script( $options = null ) {
		$config = self::get_google_maps_lazy_load_config( $options );
		if ( $config === null ) {
			return;
		}
		echo '<script type="text/javascript">window.fmcListingDetailMapLazyConfig=' . wp_json_encode( $config ) . ';</script>';
	}

	/**
	 * Enqueue Google Maps API and bootstrap. Call when a map is shown on page load (listing detail or search with default_view=map).
	 *
	 * @param array|null $options Optional. FMC settings. Defaults to get_option( 'fmc_settings' ).
	 */
	static function enqueue_google_maps( $options = null ) {
		if ( $options === null ) {
			$options = get_option( 'fmc_settings' );
		}
		if ( empty( $options['google_maps_api_key'] ) ) {
			return;
		}
		if ( ! empty( $options['google_maps_no_enqueue'] ) ) {
			return;
		}
		$bootstrap = 'window.fmcGmapsQueue=[];window.fmcGmapsWhenReady=function(f){if(window.fmcGmapsLoaded)f();else window.fmcGmapsQueue.push(f);};window.fmcGmapsReady=function(){window.fmcGmapsLoaded=true;window.fmcGmapsQueue.forEach(function(f){f();});window.fmcGmapsQueue=[];};';
		wp_register_script( 'fmc-google-maps-bootstrap', false, array(), null, false );
		wp_enqueue_script( 'fmc-google-maps-bootstrap' );
		wp_add_inline_script( 'fmc-google-maps-bootstrap', $bootstrap, 'before' );
		$maps_url = 'https://maps.googleapis.com/maps/api/js?key=' . $options['google_maps_api_key'] . '&libraries=marker&loading=async&callback=fmcGmapsReady';
		wp_enqueue_script( 'google-maps', $maps_url, array( 'fmc-google-maps-bootstrap' ), null, false );
		wp_script_add_data( 'google-maps', 'async', true );
		if ( ! has_filter( 'script_loader_tag', array( __CLASS__, 'google_maps_script_loader_tag' ) ) ) {
			add_filter( 'script_loader_tag', array( __CLASS__, 'google_maps_script_loader_tag' ), 10, 3 );
		}
	}

	/**
	 * Add async attribute to Google Maps script tag (required for loading=async best practice).
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle The script handle.
	 * @param string $src    The script src.
	 * @return string
	 */
	static function google_maps_script_loader_tag( $tag, $handle, $src ) {
		if ( 'google-maps' !== $handle ) {
			return $tag;
		}
		if ( strpos( $tag, ' async' ) === false ) {
			$tag = str_replace( ' src', ' async src', $tag );
		}
		return $tag;
	}

	/**
	 * Add data-no-minify="1" to our plugin's script tags so optimization plugins (e.g. WP Rocket) skip minifying them.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle The script handle.
	 * @param string $src    The script src.
	 * @return string
	 */
	static function script_loader_tag_no_minify( $tag, $handle, $src ) {
		if ( ! in_array( $handle, self::$no_minify_script_handles, true ) ) {
			return $tag;
		}
		if ( strpos( $tag, ' data-no-minify=' ) !== false ) {
			return $tag;
		}
		return str_replace( ' src=', ' data-no-minify="1" src=', $tag );
	}

	/**
	 * Add data-no-minify="1" to our plugin's style tags so optimization plugins (e.g. WP Rocket) skip minifying them.
	 *
	 * @param string $tag    The link tag.
	 * @param string $handle The style handle.
	 * @param string $href   The stylesheet href.
	 * @return string
	 */
	static function style_loader_tag_no_minify( $tag, $handle, $href ) {
		if ( ! in_array( $handle, self::$no_minify_style_handles, true ) ) {
			return $tag;
		}
		if ( strpos( $tag, ' data-no-minify=' ) !== false ) {
			return $tag;
		}
		return str_replace( ' href=', ' data-no-minify="1" href=', $tag );
	}

}
