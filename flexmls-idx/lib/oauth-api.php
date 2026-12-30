<?php
/**
* Contains class for the OAuth2 user authentication.
* @package API
* @subpackage OAuth2_API
*/

/**
* OAuth2 authentication user class.
* @package API
*/
#[\AllowDynamicProperties]
class flexmlsConnectPortalUser extends flexmlsAPI_OAuth {

	function __construct( $oauth_key, $oauth_secret ){
		global $fmc_version;

		$fmc_settings = get_option( 'fmc_settings' );
		$this->oauth_key = $oauth_key;
		$this->oauth_secret = $oauth_secret;
		$this->oauth_base = 'https://sparkplatform.com/openid';
		$this->oauth_redirect_uri = home_url( 'index.php/oauth/callback' );

		$this->api_base = FMC_API_BASE;
		$this->api_version = FMC_API_VERSION;
		$this->plugin_version = FMC_PLUGIN_VERSION;
		$this->api_headers = array(
			'Accept-Encoding' => 'gzip,deflate',
			'Content-Type' => 'application/json',
			'User-Agent' => 'FlexMLS WordPress Plugin/' . $this->api_version,
			'X-SparkApi-User-Agent' => 'flexmls-WordPress-Plugin/' . $this->plugin_version
		);

		$this->auth_mode = 'oauth';

		//$this->SetAccessToken( $access_token );

		//$this->SetCache( new flexmlsAPI_WordPressCache );
		//$this->SetApplicationName("flexmls-WordPress-Plugin/{$fmc_version}/VOW");
		//$this->SetCachePrefix("fmc_".get_option('fmc_cache_version')."_VOW");
		//$this->user_start_time();
		//parent::__construct( $oauth_key, $oauth_secret, $this->oauth_redirect_uri, null );

	}

	function get_all_results( $response = array() ){
		if( isset( $response[ 'success' ] ) && $response[ 'success' ] ){
			return $response[ 'results' ];
		}
		return false;
	}

	function get_from_api( $method, $service, $cache_time = 0, $params = array(), $post_data = null, $a_retry = false ){
		$json = $this->make_api_call( $method, $service, $cache_time, $params, $post_data, $a_retry );
		$return = array();
		// \FlexMLS_IDX::write_log( $json, 'From API' );

		if( array_key_exists( 'D', $json ) ){
			if( array_key_exists( 'Code', $json[ 'D' ] ) ){
				$this->last_error_code = $json[ 'D' ][ 'Code' ];
				$return[ 'api_code' ] = $json[ 'D' ][ 'Code' ];
			}
			if( array_key_exists( 'Message', $json[ 'D' ] ) ){
				$this->last_error_mess = $json[ 'D' ][ 'Message' ];
				$return[ 'api_message' ] = $json[ 'D' ][ 'Message' ];
			}
			if( array_key_exists( 'Pagination', $json[ 'D' ] ) ){
				$this->last_count = $json[ 'D' ][ 'Pagination' ][ 'TotalRows' ];
				$this->page_size = $json[ 'D' ][ 'Pagination' ][ 'PageSize' ];
				$this->total_pages = $json[ 'D' ][ 'Pagination' ][ 'TotalPages' ];
				$this->current_page = $json[ 'D' ][ 'Pagination' ][ 'CurrentPage' ];
			} else {
				$this->last_count = null;
				$this->page_size = null;
				$this->total_pages = null;
				$this->current_page = null;
			}
			if( true == $json[ 'D' ][ 'Success' ] ){
				$return[ 'success' ] = true;
				$return[ 'results' ] = $json[ 'D' ][ 'Results' ];
			} else {
				$return[ 'success' ] = false;
			}
		}
		return $return;
	}

	function make_sendable_body( $data ){
		return json_encode( array( 'D' => $data ) );
	}

  /**
  * This function tracks how long the visitor has been on the site while not logged in
  * @return time When the user visited the website, NULL if the user is logged in
  */
  function user_start_time(){
    if ($this->is_logged_in() and isset($_COOKIE['user_start_time'])){
        //mark cookie for deletion
        if( !headers_sent() ){
			setcookie( "user_start_time", "", array(
				'expires' => time() - 3600,
				'path' => '/',
				'samesite' => 'Lax'
			) );
		}
        return NULL;
    }
    else if (!isset($_COOKIE['user_start_time']) and (!headers_sent())){
      setcookie( 'user_start_time', time(), array(
		  'expires' => time() + 60*60*24*30,
		  'path' => '/',
		  'samesite' => 'Lax'
	  ) );
    }
    return isset($_COOKIE['user_start_time']) ? $_COOKIE['user_start_time'] : time();
  }

  /**
  * Returns the URI which OAuth redirects to.
  * @static
  * @return string The URI.
  */
  static function redirect_uri(){
    return home_url( 'index.php/oauth/callback' );
  }

	public static function spark_oauth_cookie_options( $expires ){
		return array(
			'expires'  => $expires,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	public static function set_spark_oauth_cookie( $value, $expires ){
		if( headers_sent() ){
			return false;
		}
		return setcookie( 'spark_oauth', $value, self::spark_oauth_cookie_options( $expires ) );
	}

	/* ------------------------------------------------------------------ *
	 * OAuth CSRF state nonce (WP-1446)
	 *
	 * A random nonce is stored in a short-lived HttpOnly cookie and echoed through the OAuth
	 * `state` parameter. On callback the two are compared, so an attacker cannot trick a visitor
	 * into completing a login with an authorization code the attacker obtained (login CSRF /
	 * session fixation). Enforcement is defensive: if the cookie is absent on callback (e.g. an
	 * aggressive CDN stripped or cached the Set-Cookie, or cookies are disabled) the login is
	 * allowed so portal sign-in keeps working, unless the `fmc_oauth_state_strict` filter opts in.
	 * ------------------------------------------------------------------ */

	public static function oauth_state_cookie_name(){
		return 'fmc_oauth_state';
	}

	private static function is_valid_oauth_state_nonce( $value ){
		return is_string( $value ) && (bool) preg_match( '/^[a-f0-9]{32}$/', $value );
	}

	/**
	 * Ensure a CSRF state nonce cookie exists for this browser. Hooked on `init`; set-if-absent so
	 * the value is stable across page loads and multiple tabs. Skipped on the OAuth callback itself
	 * so we never clobber the browser-sent nonce before it can be verified.
	 */
	public static function ensure_oauth_state_cookie(){
		if( headers_sent() ){
			return;
		}
		// The callback carries both code and state; don't mint a new nonce there.
		if( isset( $_GET[ 'code' ] ) && isset( $_GET[ 'state' ] ) ){
			return;
		}
		$name = self::oauth_state_cookie_name();
		if( isset( $_COOKIE[ $name ] ) && self::is_valid_oauth_state_nonce( $_COOKIE[ $name ] ) ){
			return;
		}
		$nonce = bin2hex( random_bytes( 16 ) );
		if( setcookie( $name, $nonce, self::spark_oauth_cookie_options( time() + HOUR_IN_SECONDS ) ) ){
			// Mirror into $_COOKIE so a login link rendered later this same request embeds it.
			$_COOKIE[ $name ] = $nonce;
		}
	}

	/**
	 * The CSRF state nonce currently stored for this browser (empty string when none/invalid).
	 */
	public static function get_oauth_state_nonce(){
		$name = self::oauth_state_cookie_name();
		if( isset( $_COOKIE[ $name ] ) && self::is_valid_oauth_state_nonce( $_COOKIE[ $name ] ) ){
			return $_COOKIE[ $name ];
		}
		return '';
	}

	/**
	 * Verify the nonce echoed back in the OAuth `state` against the one stored for this browser.
	 *
	 * @param string $state_nonce Nonce extracted from the returned state parameter.
	 * @return bool True when the login may proceed, false when it must be rejected.
	 */
	public static function verify_oauth_state_nonce( $state_nonce ){
		$cookie_nonce = self::get_oauth_state_nonce();
		$strict       = (bool) apply_filters( 'fmc_oauth_state_strict', false );

		if( '' === $cookie_nonce ){
			if( $strict ){
				return false;
			}
			error_log( 'Flexmls IDX: OAuth state nonce cookie missing on callback; allowing login (WP-1446, defensive mode).' );
			return true;
		}

		return is_string( $state_nonce ) && '' !== $state_nonce && hash_equals( $cookie_nonce, $state_nonce );
	}

	/**
	 * Expire the CSRF state nonce cookie (single-use: called after a successful login).
	 */
	public static function clear_oauth_state_nonce(){
		if( headers_sent() ){
			return;
		}
		$name = self::oauth_state_cookie_name();
		setcookie( $name, '', self::spark_oauth_cookie_options( time() - DAY_IN_SECONDS ) );
		unset( $_COOKIE[ $name ] );
	}

	private function parse_spark_oauth_raw(){
		global $spark_oauth_global;

		// In-request cache: reflects the most recent write (login/refresh) this request. (WP-1445)
		if( !empty( $spark_oauth_global ) && is_array( $spark_oauth_global ) ){
			return $spark_oauth_global;
		}

		if( ! isset( $_COOKIE[ 'spark_oauth' ] ) || '' === $_COOKIE[ 'spark_oauth' ] ){
			return array();
		}

		$cookie = (string) $_COOKIE[ 'spark_oauth' ];

		// New model (WP-1445): the cookie holds an opaque session id; the tokens live server-side.
		if( \FlexMLS\Portal\SessionStore::looks_like_session_id( $cookie ) ){
			$tokens = \FlexMLS\Portal\SessionStore::read( $cookie );
			return is_array( $tokens ) ? $tokens : array();
		}

		// Legacy (pre-WP-1445): the cookie held the inline JSON token payload. Keep these visitors
		// signed in; they are upgraded to a server-side session on their next token write/refresh.
		$decoded = json_decode( stripslashes( $cookie ), true );
		if( is_array( $decoded ) ){
			return $decoded;
		}

		return array();
	}

	private function get_spark_oauth(){
		$spark_oauth = $this->parse_spark_oauth_raw();
		if( $this->spark_oauth_has_token( $spark_oauth ) ){
			return $spark_oauth;
		}
		return null;
	}

	private function spark_oauth_has_token( $spark_oauth ){
		return !empty( $this->get_oauth_access_token( $spark_oauth ) );
	}

	private function get_oauth_access_token( $spark_oauth ){
		if( !is_array( $spark_oauth ) ){
			return '';
		}
		if( !empty( $spark_oauth[ 'last_token' ] ) ){
			return $spark_oauth[ 'last_token' ];
		}
		if( !empty( $spark_oauth[ 'access_token' ] ) ){
			return $spark_oauth[ 'access_token' ];
		}
		return '';
	}

	private function is_portal_user_service( $service ){
		return 0 === strpos( $service, 'my/' )
			|| 0 === strpos( $service, 'savedsearches' )
			|| 0 === strpos( $service, 'listingcarts' );
	}

	private function clear_spark_oauth_cookie(){
		self::clear_session();
	}

	/**
	 * Destroy the current portal session: delete the server-side record (WP-1445), clear the
	 * in-request cache, and expire the cookie. Static so logout flows outside an instance can
	 * reuse it.
	 */
	public static function clear_session(){
		global $spark_oauth_global;
		if( isset( $_COOKIE[ 'spark_oauth' ] ) ){
			\FlexMLS\Portal\SessionStore::delete( (string) $_COOKIE[ 'spark_oauth' ] );
		}
		$spark_oauth_global = array();
		self::set_spark_oauth_cookie( '', time() - DAY_IN_SECONDS );
		unset( $_COOKIE[ 'spark_oauth' ] );
	}

  /**
  * Returns if the user is logged in or not.
  * @return bool If user is logged in
  */
	public function is_logged_in(){
		if( !empty( $this->get_spark_oauth() ) ){
			$this->maybe_rotate_session();
			return true;
		}
		if( isset( $_COOKIE[ 'spark_oauth' ] ) && '' !== $_COOKIE[ 'spark_oauth' ] ){
			$this->clear_spark_oauth_cookie();
		}
		return false;
	}

	/**
	 * Periodically re-issue the client session id (session-fixation mitigation / sliding expiry),
	 * at most once per request and only in a safe context where we can set a response cookie.
	 * Only applies to server-side sessions (WP-1445); legacy inline cookies are left alone. (WP-1445)
	 */
	private function maybe_rotate_session(){
		static $done = false;
		if( $done ){
			return;
		}
		$done = true;

		// Don't rotate on AJAX/REST/CLI or once output has started: a new Set-Cookie would be lost,
		// and a concurrent background request could still be carrying the old id.
		if( headers_sent() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ){
			return;
		}
		if( ! isset( $_COOKIE[ 'spark_oauth' ] ) ){
			return;
		}
		$id = (string) $_COOKIE[ 'spark_oauth' ];
		if( ! \FlexMLS\Portal\SessionStore::looks_like_session_id( $id ) ){
			return;
		}
		$new_id = \FlexMLS\Portal\SessionStore::maybe_rotate( $id );
		if( $new_id !== $id ){
			self::set_spark_oauth_cookie( $new_id, time() + 30 * DAY_IN_SECONDS );
			$_COOKIE[ 'spark_oauth' ] = $new_id;
		}
	}

  /**
  * Logs user out. Does NOT end the user's SESSION.
  * Does NOT delete any cookies which may exist.
  */
	public function log_out(){
		self::clear_session(); // Delete the server-side session record and expire the cookie. (WP-1445)
		$OAuth = new \SparkAPI\OAuth();
		//$OAuth->log_out();
		$request = $OAuth->sign_request( array(
			'cache_duration' => 0,
			'method' => 'GET',
			'params' => array( '_select' => 'DisplayName' ),
			'post_data' => array(),
			'service' => 'my/contact'
		) );

		delete_transient( 'flexmls_query_' . $request[ 'transient_name' ] );

		$request = $OAuth->sign_request( array(
			'cache_duration' => 0,
			'method' => 'GET',
			'params' => array(),
			'post_data' => array(),
			'service' => 'listingcarts'
		) );

		delete_transient( 'flexmls_query_' . $request[ 'transient_name' ] );

		$request = $OAuth->sign_request( array(
			'cache_duration' => 0,
			'method' => 'GET',
			'params' => array( '_select' => 'Name' ),
			'post_data' => array(),
			'service' => 'savedsearches'
		) );

		delete_transient( 'flexmls_query_' . $request[ 'transient_name' ] );

		return true;
	}

  /**
  * Gets the URI of the Site Owner's Portal Page
  * @param bool $signup If true, returns the portal signup page instead of login page.
  * @param string $page_override URI of current page/state (For Ajax Use)
  * @return string URI of the portal page
  */
  public function get_portal_page($signup=false, $additional_state_params=array(), $page_override=null){
    global $fmc_api;
    $options = get_option('fmc_settings');
    $Name = $fmc_api->GetPortal();
    
    // Handle case when API key is disabled or GetPortal() returns false/null
    $portal_name = '';
    if (is_array($Name) && !empty($Name) && isset($Name[0]['Name'])) {
      $portal_name = $Name[0]['Name'];
    }
    
    //$raw_state = "http://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
    $protocol = (is_ssl()) ? 'https' : 'http';
    $raw_state = parse_url("$protocol://" . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : ''));
    if ($page_override != null and count($additional_state_params)>0){
      $raw_state = parse_url($page_override);
    }

    if (isset($raw_state['query'])){
      parse_str($raw_state['query'], $query_params);
    } else {
      $query_params=array();
    }
    $raw_state['query'] = http_build_query(array_merge($query_params, $additional_state_params));

    if ($page_override != null and count($additional_state_params)>0){
      $page = explode('?',$page_override);
      $state = $page[0].'?'.$raw_state['query'];
    }
    else
      $state = "$protocol://" . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');

    // Embed the CSRF state nonce so it round-trips through Spark and can be verified on
    // callback. Stripped from the return URL again in the callback handler. (WP-1446)
    $state_nonce = self::get_oauth_state_nonce();
    if ( '' !== $state_nonce ) {
      $state = add_query_arg( 'fmc_oauth_state', $state_nonce, $state );
    }

    $page_conditions = array(
      'response_type' =>'code',
      'client_id' =>  $options['oauth_key'],
      'redirect_uri' => $this->redirect_uri(),
      'state' => $state,
    );
    $main_link = "https://portal.flexmls.com/r/login/";
    if (!empty($portal_name)) {
      $main_link .= $portal_name;
    }
    if ($signup)
      $main_link.='/signup/';
    return $main_link . '?' . http_build_query($page_conditions);
  }

  /**
  * Wrapper for an API request to get User's information needed.
  *   @link is_logged_in
  * @return Array
  */
	public function get_info(){
		if( !$this->is_logged_in() ){
			return null;
		}
		if( !isset( $this->user_info ) ){
			$me = $this->get_from_api( 'GET', 'my/contact', 10 * MINUTE_IN_SECONDS, array( '_select' => 'DisplayName' ) );
			if( 1 == $me[ 'success' ] ){
				$this->user_info = $me[ 'results' ][ 0 ];
			}
			//return $this->return_first_result( $this->MakeAPICall("GET", "my/contact", "10m", $params) );
			//$this->user_info = $this->MyContact( array( '_select' => 'DisplayName' ) );
		}
		return $this->user_info;
	}

	public function CreateSavedSearch( $data ){
		return $this->get_all_results( $this->get_from_api( 'POST', 'savedsearches', 0, [], $data ) );
	}

	public function GetMySavedSearches( $contact_id ){
		return $this->get_all_results( $this->get_from_api( 'GET', 'savedsearches', 0, array( '_select' => 'Name', '_limit' => 25 ) ) );
	}

  /**
  * Wrapper for an API request to get User's Listing Carts.
  * @return Array
  */
	public function GetListingCarts(){
		if( !isset( $this->carts ) ){
			$this->carts = $this->get_all_results( $this->get_from_api( 'GET', 'listingcarts' ) );
			//$this->carts = parent::GetListingCarts();
		}
		return $this->carts;
	}

  /*
  All of the Following functions were overloaded
  from the parent function to use SESSION vars for access tokens
  */
	function Grant( $code, $type = 'authorization_code' ){
		global $spark_oauth_global;
		$spark_oauth = $this->parse_spark_oauth_raw();
		$body = array(
			'client_id' => $this->oauth_key,
			'client_secret' => $this->oauth_secret,
			'grant_type' => $type,
			'redirect_uri' => $this->oauth_redirect_uri
		);

		if( 'authorization_code' == $type ){
			$body[ 'code' ] = $code;
		}
		if( 'refresh_token' == $type ){
			$body[ 'refresh_token' ] = $code;
		}

		$response = $this->make_api_call( 'POST', 'oauth2/grant', '1s', array(), json_encode( $body ) );

		if( isset( $response[ 'access_token' ] ) ){
			// A refresh_token grant does not always return a new refresh token; keep the existing one
			// so the session can still be refreshed again later. (WP-1443)
			$refresh_token = ( isset( $response[ 'refresh_token' ] ) && '' !== $response[ 'refresh_token' ] )
				? $response[ 'refresh_token' ]
				: ( is_array( $spark_oauth ) && ! empty( $spark_oauth[ 'refresh_token' ] ) ? $spark_oauth[ 'refresh_token' ] : null );
			$spark_oauth_global = array(
				'access_token' => $response[ 'access_token' ],
				'last_token' => $response[ 'access_token' ],
				'refresh_token' => $refresh_token
			);
			// Persist the tokens server-side and put only an opaque session id in the cookie. The
			// in-request cache ($spark_oauth_global) is set above so this request still works even if
			// storage is unavailable, and persist_spark_oauth reuses the existing session id (if any)
			// so a token refresh keeps the same session. (WP-1445)
			if( null === $this->persist_spark_oauth( $spark_oauth_global ) ){
				// Server-side storage unavailable (e.g. no OpenSSL). Log it; the session won't persist
				// across requests, but we never fall back to writing raw tokens into the cookie. (WP-1445)
				error_log( 'Flexmls IDX: unable to persist portal OAuth session server-side (WP-1445).' );
			}
			//$this->SetAccessToken( $response[ 'access_token' ] );
			//$this->SetRefreshToken( $response[ 'refresh_token' ] );
			if( is_callable( $this->access_change_callback ) ){
				call_user_func( $this->access_change_callback, 'oauth', array( 'access_token' => $response[ 'access_token' ], 'refresh_token' => $refresh_token ));
			}
			return true;
		}
		return false;
	}

	/**
	 * Attempt to renew the portal user's OAuth access token using the stored refresh token.
	 * On success the stored portal session is updated with the new tokens. (WP-1443)
	 *
	 * @return bool True if a new access token was obtained.
	 */
	private function refresh_oauth_token(){
		$spark_oauth = $this->parse_spark_oauth_raw();
		if( ! is_array( $spark_oauth ) || empty( $spark_oauth[ 'refresh_token' ] ) ){
			return false;
		}
		return (bool) $this->Grant( $spark_oauth[ 'refresh_token' ], 'refresh_token' );
	}

	function make_api_call( $method, $service, $cache_time = 0, $params = array(), $post_data = null, $a_retry = false ){
		$spark_oauth = $this->get_spark_oauth();
		$oauth_token = $this->get_oauth_access_token( $spark_oauth );

		if( $this->is_portal_user_service( $service ) && empty( $oauth_token ) ){
			// No usable access token on hand, but a stored refresh token may let us silently
			// re-establish the session instead of forcing the visitor to log in again. (WP-1443)
			if( ! $a_retry && $this->refresh_oauth_token() ){
				$oauth_token = $this->get_oauth_access_token( $this->get_spark_oauth() );
			}
			if( empty( $oauth_token ) ){
				return array(
					'D' => array(
						'Success' => false,
						'Code' => 401,
						'Message' => 'Portal login required',
					),
				);
			}
		}

		if( !empty( $oauth_token ) ){
			$this->api_headers[ 'Authorization' ] = 'OAuth ' . $oauth_token;
		}

		$seconds_to_cache = \FlexMLS\Admin\Formatter::parse_cache_time( $cache_time );

		$method = sanitize_text_field( $method );

		$request = array(
			'cache_duration' => $seconds_to_cache,
			'method' => $method,
			'params' => $params,
			'post_data' => $post_data,
			'service' => $service
		);

		$request = $this->sign_request( $request );

		$transient_name = 'flexmls_query_' . $request[ 'transient_name' ];

		$is_auth_request = ( 'session' == $request[ 'service' ] ? true : false );

		if( $is_auth_request ){
			return $this->generate_auth_token();
		}

		$return = array();

		if( false === ( $json = get_transient( $transient_name ) ) ){
			$url = 'https://' . $this->api_base . '/' . $this->api_version . '/' . $service . '?' . $request[ 'query_string' ];
			$json = array();
			$args = array(
				'method' => $method,
				'headers' => $this->api_headers,
				'body' => $post_data
			);
			$response = wp_remote_request( $url, $args );

			$return = array(
				'http_code' => wp_remote_retrieve_response_code( $response )
			);

			if( is_wp_error( $response ) ){
				add_action( 'admin_notices', array( $this, 'admin_notices_api_connection_error' ) );
				return $return;
			}
			$json = json_decode( wp_remote_retrieve_body( $response ), true );
			if( !is_array( $json ) ){
				// The response wasn't JSON as expected so bail out with the original, unparsed body
				$return[ 'body' ] = $json;
				return $return;
			}
			if( array_key_exists( 'D', $json ) ){
				$d_success = isset( $json[ 'D' ][ 'Success' ] ) && true == $json[ 'D' ][ 'Success' ];
				if( $d_success && 'GET' == strtoupper( $method ) && $service != 'oauth2/grant' ){
					//set_transient( 'flexmls_query_' . $request[ 'transient_name' ], $json, $seconds_to_cache );
				} elseif( ! $a_retry && ! $d_success && ! \FlexMLS\Admin\ConnectionPause::should_block_auto_token_refresh() ){
					$http_code          = (int) wp_remote_retrieve_response_code( $response );
					$needs_auth_refresh = $this->response_requires_auth_token_refresh( $json );
					$refreshed          = false;

					// Portal (OAuth) user calls: the visitor's access token may have expired. Renew it
					// from the stored refresh token so they stay signed in rather than being silently
					// logged out. (WP-1443)
					if( $this->is_portal_user_service( $service ) && ( $needs_auth_refresh || 401 === $http_code ) ){
						$refreshed = $this->refresh_oauth_token();
					}

					// Plugin API session AuthToken refresh (existing behavior).
					if( $needs_auth_refresh ){
						delete_transient( 'flexmls_auth_token' );
						$SparkAPI = new \SparkAPI\Core();
						if( $SparkAPI->generate_auth_token( 'auto' ) ){
							$refreshed = true;
						}
					}

					if( $refreshed ){
						$json = $this->make_api_call( $method, $service, 0, $params, $post_data, true );
					}
				}
			}
		}
		return $json;
	}

	/**
	 * Whether an API failure should clear the cached AuthToken and retry once.
	 *
	 * @param mixed $json Decoded API response.
	 * @return bool
	 */
	protected function response_requires_auth_token_refresh( $json ) {
		if ( ! is_array( $json ) || ! isset( $json['D'] ) || ! is_array( $json['D'] ) ) {
			return false;
		}
		$d = $json['D'];
		if ( isset( $d['Success'] ) && true == $d['Success'] ) {
			return false;
		}
		$code = isset( $d['Code'] ) ? (int) $d['Code'] : 0;
		if ( 1010 === $code || 1015 === $code ) {
			return false;
		}
		if ( 1020 === $code ) {
			return true;
		}
		$message = isset( $d['Message'] ) ? (string) $d['Message'] : '';
		if ( '' !== $message && preg_match( '/auth\s*token|session\s*token|token.*(expired|invalid)|(expired|invalid).*token/i', $message ) ) {
			return true;
		}
		return false;
	}

	function SetAccessToken( $token ){
		global $spark_oauth_global;
		$spark_oauth = $this->parse_spark_oauth_raw();
		if( !is_array( $spark_oauth ) ){
			$spark_oauth = array();
		}

		$spark_oauth[ 'access_token' ] = $token;
		$spark_oauth[ 'last_token' ] = $token;
		$spark_oauth_global = $spark_oauth;
		$this->persist_spark_oauth( $spark_oauth );
	}

	function SetRefreshToken($token) {
		global $spark_oauth_global;
		$spark_oauth = $this->parse_spark_oauth_raw();
		if( !is_array( $spark_oauth ) ){
			$spark_oauth = array();
		}

		$spark_oauth[ 'refresh_token' ] = $token;
		$spark_oauth_global = $spark_oauth;
		$this->persist_spark_oauth( $spark_oauth );
	}

	/**
	 * Persist a token payload server-side and keep only the opaque session id in the cookie,
	 * preserving the session-id-only invariant for any writer. (WP-1445)
	 */
	private function persist_spark_oauth( array $spark_oauth ){
		$existing_id = ( isset( $_COOKIE[ 'spark_oauth' ] ) && \FlexMLS\Portal\SessionStore::looks_like_session_id( $_COOKIE[ 'spark_oauth' ] ) )
			? (string) $_COOKIE[ 'spark_oauth' ]
			: null;
		$session_id = \FlexMLS\Portal\SessionStore::store( $spark_oauth, $existing_id );
		if( null !== $session_id ){
			self::set_spark_oauth_cookie( $session_id, time() + 30 * DAY_IN_SECONDS );
			// Mirror into $_COOKIE so a read later in this same request sees the new session id.
			$_COOKIE[ 'spark_oauth' ] = $session_id;
		}
		return $session_id;
	}

	function sign_request( $request ){
		$options = get_option( 'fmc_settings' );
		$security_string = $options[ 'api_secret' ] . 'ApiKey' . $options[ 'api_key' ];

		$request[ 'cacheable_query_string' ] = build_query( $request[ 'params' ] );
		$params = $request[ 'params' ];

		$post_body = '';
		if( 'POST' == $request[ 'method' ] && !empty( $request[ 'post_data' ] ) ){
			// the request is to post some JSON data back to the API (like adding a contact)
			$post_body = $request[ 'post_data' ];
		}

		$is_auth_request = ( 'session' == $request[ 'service' ] ? true : false );

		if( $is_auth_request ){
			$params[ 'ApiKey' ] = $options[ 'api_key' ];
		} else {
			$params[ 'AuthToken' ] = '';
			$auth_token = get_transient( 'flexmls_auth_token' );
			if( $auth_token ){
				$params[ 'AuthToken' ] = $auth_token[ 'D' ][ 'Results' ][ 0 ][ 'AuthToken' ];
			}

			$security_string .= 'ServicePath' . rawurldecode( '/' . $this->api_version . '/' . $request[ 'service' ] );

			ksort( $params );

			$params_encoded = array();

			foreach( $params as $key => $value ){
				$security_string .= $key . $value;
				$params_encoded[ $key ] = urlencode( $value );
			}
		}
		if( !empty( $post_body ) ){
			// add the post data to the end of the security string if it exists
			$security_string .= $post_body;
		}

		$params_encoded[ 'ApiSig' ] = md5( $security_string );

		$request[ 'params' ] = $params_encoded;

		$request[ 'query_string' ] = build_query( $params_encoded );

		if( isset( $params_encoded[ 'AuthToken' ] ) ){
			unset( $params_encoded[ 'AuthToken' ] );
		}
		unset( $params_encoded[ 'ApiSig' ] );

		$params_encoded[ $request[ 'method' ] ] = $request[ 'service' ];

		$request[ 'transient_name' ] = sha1( build_query( $params_encoded ) );

		return $request;
	}

	function AddListingsToCart( $id, $listings ){
		$data = array( 'ListingIds' => $listings );
		return $this->get_all_results( $this->get_from_api( 'POST', 'listingcarts/' . $id, 0, array(), $this->make_sendable_body( $data ) ) );
		//return $this->return_all_results( $this->MakeAPICall("POST", "listingcarts/".$id, 0, array(), $this->make_sendable_body($data) ) );
	}

	function DeleteListingsFromCart( $id, $listing ){
		return $this->get_all_results( $this->get_from_api( 'DELETE', 'listingcarts/' . $id . '/listings/' . $listing ) );
		//return $this->return_all_results( $this->MakeAPICall("DELETE", "listingcarts/".$id."/listings/".$listing) );
	}

}


?>
