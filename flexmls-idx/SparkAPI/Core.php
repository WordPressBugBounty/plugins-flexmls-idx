<?php
/**
 * Core functionalities for the SparkAPI.
 *
 * This file provides the main class responsible for handling various operations
 * related to the Spark API within the WordPress context.
 *
 * @package    SparkAPI
 * @subpackage Core
 * @category   API
 */

namespace SparkAPI;

defined( 'ABSPATH' ) || die( 'This plugin requires WordPress' );

/**
 * Core class
 *
 * This class provides functionalities for making API calls to the Flexmls IDX API, generating authentication tokens,
 * handling cache, and processing API responses.
 */
#[\AllowDynamicProperties]
class Core {

	/**
	 * The base URL of the Flexmls IDX API.
	 *
	 * @var string $api_base
	 */
	protected $api_base;

	/**
	 * The headers to be included in API requests.
	 *
	 * @var array $api_headers
	 */
	protected $api_headers;

	/**
	 * The version of the Flexmls IDX API.
	 *
	 * @var string $api_version
	 */
	protected $api_version;

	/**
	 * The version of the Flexmls WordPress Plugin.
	 *
	 * @var string $plugin_version
	 */
	protected $plugin_version;

	/**
	 * User IP address for API 
	 *
	 * @var string $user_ip
	 */
	protected $user_ip;

	/**
	 * User-Agent for API 
	 *
	 * @var string $user_agent
	 */
	protected $user_agent;

	/** Lock TTL (seconds) for auth token generation. */
	private const AUTH_LOCK_TTL = 30;

	/** Time (ms) to wait after claiming lock before re-checking. */
	private const AUTH_LOCK_WAIT_MS = 200;

	/** Max age (seconds) of lock timestamp to consider we still hold it. */
	private const AUTH_LOCK_MAX_AGE = 25;

	/** How long (seconds) to wait for another request to set the auth token. */
	private const AUTH_POLL_MAX_WAIT = 25;

	/** Lock TTL (seconds) for query cache single-flight. */
	private const QUERY_LOCK_TTL = 60;

	/** Time (ms) to wait after claiming query lock before re-checking. */
	private const QUERY_LOCK_WAIT_MS = 300;

	/** Max age (seconds) of query lock timestamp to consider we still hold it. */
	private const QUERY_LOCK_MAX_AGE = 55;

	/** How long (seconds) to wait for another request to fill query cache. */
	private const QUERY_POLL_MAX_WAIT = 20;

	/**
	 * Total seconds allowed for a Spark HTTP request body (WordPress default is 5).
	 * Listing searches with filters/expand often need longer than 5s on cold cache.
	 */
	private const HTTP_TIMEOUT = 15;

	/** Seconds allowed to establish the TCP/TLS connection to Spark. */
	private const HTTP_CONNECT_TIMEOUT = 5;

	/**
	 * Milliseconds allowed to establish the TCP/TLS connection to Spark, per attempt.
	 * Healthy connects complete in well under this; a failed connect is retried once
	 * (see with_spark_http_timeouts), so worst-case connect time stays near the old 5s.
	 */
	private const HTTP_CONNECT_TIMEOUT_MS = 2500;

	/** Sentinel widget/API error code when a Spark HTTP call times out. */
	const ERROR_HTTP_TIMEOUT = 'http_timeout';

	/** Sentinel widget/API error code for other Spark HTTP transport failures. */
	const ERROR_HTTP_TRANSPORT = 'http_error';

	/**
	 * Per-request flag: a Spark transport call (connect/timeout) already failed this
	 * request. Each widget/shortcode builds its own Core instance, so this static lets
	 * later calls in the same page load fail fast instead of each waiting on the network.
	 *
	 * @var bool
	 */
	private static $transport_failing = false;

	/**
	 * Option that lists Spark/query transient keys for bulk deletes under external object cache.
	 * Must never autoload — can be ~80KB and was previously loaded on every request.
	 */
	const TRACKED_TRANSIENTS_OPTION = 'fmc_tracked_transients';

	/**
	 * Try to acquire a transient-based lock (single-flight across requests).
	 *
	 * @param string $lock_key    Transient key for the lock.
	 * @param int    $ttl_seconds Lock TTL in seconds.
	 * @param int    $wait_ms     Milliseconds to wait after setting lock before re-reading.
	 * @param int    $max_age     Max age in seconds of lock timestamp to consider we hold it.
	 * @return bool True if this request holds the lock.
	 */
	private function try_acquire_lock( $lock_key, $ttl_seconds, $wait_ms, $max_age ) {
		// Don't steal a lock another request already holds (add-if-absent): if a fresh
		// lock exists, become a waiter instead of starting a duplicate /session or query.
		$existing = self::get_transient_uncached( $lock_key );
		if ( is_array( $existing ) && isset( $existing['ts'] ) && ( time() - (int) $existing['ts'] ) < $max_age ) {
			return false;
		}

		$lock_id = wp_generate_uuid4();
		set_transient( $lock_key, array( 'id' => $lock_id, 'ts' => time() ), $ttl_seconds );
		usleep( $wait_ms * 1000 );
		$lock = get_transient( $lock_key );
		return is_array( $lock )
			&& isset( $lock['id'], $lock['ts'] )
			&& $lock['id'] === $lock_id
			&& ( time() - (int) $lock['ts'] ) < $max_age;
	}

	/**
	 * Release a transient-based lock.
	 *
	 * @param string $lock_key Transient key for the lock.
	 */
	private function release_lock( $lock_key ) {
		delete_transient( $lock_key );
	}

	/**
	 * Read a transient from storage rather than this request's in-memory copy.
	 *
	 * Lock and waiter state is written by other requests while this one runs. Without a
	 * persistent object cache, WordPress caches a missing option as missing for the rest of
	 * the request ("notoptions"), so plain get_transient() polling would never see the lock
	 * holder's result. Some Memcached drop-ins cache misses locally as well.
	 *
	 * @param string $transient Transient name.
	 * @return mixed Transient value, or false when not set.
	 */
	private static function get_transient_uncached( $transient ) {
		if ( wp_using_ext_object_cache() ) {
			// $force refreshes the local copy from the backend before get_transient() reads it.
			wp_cache_get( $transient, 'transient', true );
			return get_transient( $transient );
		}

		$option     = '_transient_' . $transient;
		$timeout    = '_transient_timeout_' . $transient;
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && ( isset( $notoptions[ $option ] ) || isset( $notoptions[ $timeout ] ) ) ) {
			unset( $notoptions[ $option ], $notoptions[ $timeout ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( $timeout, 'options' );

		return get_transient( $transient );
	}

	/**
	 * Poll for a transient set by the lock holder, bailing early if the holder records
	 * a transport failure (so waiters don't hang the full timeout and then pile on with
	 * their own network call during an outage).
	 *
	 * @param string $transient_name Transient key to wait for.
	 * @param int    $max_wait_sec   Max seconds to wait.
	 * @param int    $interval_ms    Milliseconds between checks.
	 * @return mixed Transient value when found, or false (not found, or holder failed).
	 */
	private function wait_for_value_or_transport_failure( $transient_name, $max_wait_sec, $interval_ms = 250 ) {
		$deadline = microtime( true ) + $max_wait_sec;
		$baseline = (int) ( self::get_transient_uncached( 'flexmls_spark_transport_fail' ) ?: 0 );
		do {
			$value = self::get_transient_uncached( $transient_name );
			if ( false !== $value && '' !== $value ) {
				return $value;
			}
			$fail_at = (int) ( self::get_transient_uncached( 'flexmls_spark_transport_fail' ) ?: 0 );
			if ( $fail_at > $baseline ) {
				// The lock holder just failed to connect; stop waiting.
				self::$transport_failing = true;
				self::mark_response_uncacheable();
				return false;
			}
			usleep( $interval_ms * 1000 );
		} while ( microtime( true ) < $deadline );
		return false;
	}

	/**
	 * Record that a Spark transport call failed this request. Sets a per-request flag
	 * (fast-fail for later calls in this page load) and a short cross-request marker
	 * (lets waiters blocked on the lock bail out early).
	 *
	 * @return void
	 */
	private function note_transport_failure() {
		self::$transport_failing = true;
		set_transient( 'flexmls_spark_transport_fail', time(), 15 );
	}

	/**
	 * Record that a Spark transport call succeeded, clearing the fast-fail state.
	 *
	 * @return void
	 */
	private function note_transport_success() {
		self::$transport_failing = false;
		delete_transient( 'flexmls_spark_transport_fail' );
	}

	/**
	 * Classify a WordPress HTTP WP_Error into a stable sentinel code + message.
	 *
	 * @param \WP_Error $error Transport error from wp_remote_*.
	 * @return array{code: string, message: string}
	 */
	private function classify_http_wp_error( $error ) {
		$message = $error instanceof \WP_Error ? $error->get_error_message() : '';
		$is_timeout = ( false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'timeout' ) );
		return array(
			'code'    => $is_timeout ? self::ERROR_HTTP_TIMEOUT : self::ERROR_HTTP_TRANSPORT,
			'message' => $message,
		);
	}

	/**
	 * Apply a transport WP_Error onto last_error_* for widget/admin messaging.
	 *
	 * @param \WP_Error $error Transport error from wp_remote_*.
	 * @return array{code: string, message: string}
	 */
	private function apply_http_wp_error( $error ) {
		$classified            = $this->classify_http_wp_error( $error );
		$this->last_error_code = $classified['code'];
		$this->last_error_mess = $classified['message'];
		return $classified;
	}

	/**
	 * Run a Spark HTTP call with explicit total + connect timeouts.
	 *
	 * @param callable $callback Receives no args; should call wp_remote_*.
	 * @return mixed Return value of $callback.
	 */
	private function with_spark_http_timeouts( $callback, $safe_to_resend = false ) {
		$pool         = self::connection_pool();
		$force_fresh  = false;
		$curl_handler = function ( $handle ) use ( $pool, &$force_fresh ) {
			if ( function_exists( 'curl_setopt' ) && ( is_resource( $handle ) || $handle instanceof \CurlHandle ) ) {
				if ( defined( 'CURLOPT_CONNECTTIMEOUT_MS' ) ) {
					curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT_MS, self::HTTP_CONNECT_TIMEOUT_MS );
				} else {
					curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, (int) ceil( self::HTTP_CONNECT_TIMEOUT_MS / 1000 ) );
				}
				if ( null !== $pool ) {
					// Reuse one TCP/TLS connection across the plugin's Spark calls so a
					// page (and, on PHP 8.5+, a worker) does not open a new socket per call.
					// Reduces NAT/ephemeral-port pressure on shared hosts (e.g. WP Engine).
					curl_setopt( $handle, CURLOPT_SHARE, $pool );
					if ( $force_fresh && defined( 'CURLOPT_FRESH_CONNECT' ) ) {
						// Retry after a stale pooled connection: skip the dead socket.
						curl_setopt( $handle, CURLOPT_FRESH_CONNECT, true );
					}
				}
			}
		};
		add_action( 'http_api_curl', $curl_handler, 10, 1 );
		try {
			$response = $callback();
			// Retry once on a failed connection (nothing was sent, so even a POST is
			// safe to repeat). The fresh attempt gets a new source port / NAT mapping.
			// Read/operation timeouts are not retried: the request may already be
			// processing server-side.
			if ( $this->is_connect_failure( $response ) ) {
				error_log( '[Flexmls IDX] Spark connection failed, retrying once: ' . $response->get_error_message() );
				$response = $callback();
			} elseif ( $safe_to_resend && null !== $pool && $this->is_stale_reuse_failure( $response ) ) {
				// A pooled keep-alive connection was dropped by the server/proxy and
				// reused while dead (empty reply / recv failure). Safe to resend only
				// for idempotent requests; force a brand-new connection this time.
				error_log( '[Flexmls IDX] Spark reused connection was stale, retrying once: ' . $response->get_error_message() );
				$force_fresh = true;
				$response    = $callback();
			}
			return $response;
		} finally {
			remove_action( 'http_api_curl', $curl_handler, 10 );
		}
	}

	/**
	 * Whether a wp_remote_* response is a connection-establishment failure (as opposed
	 * to a response/read timeout), i.e. safe to retry on a fresh connection.
	 *
	 * @param mixed $response Return value from wp_remote_*.
	 * @return bool
	 */
	private function is_connect_failure( $response ) {
		if ( ! is_wp_error( $response ) ) {
			return false;
		}
		$message = (string) $response->get_error_message();
		// cURL 7 = couldn't connect. cURL 28 is reused for both connect timeouts
		// ("Connection timeout after N ms") and read timeouts ("Operation timed out
		// after N ms"); only the connection-phase messages below are retried.
		return 1 === preg_match( '/cURL error 7\b/i', $message )
			|| 1 === preg_match( '/Connection tim(?:e|ed) ?out|Failed to connect|Could not resolve host|Resolving timed out|Immediate connect fail/i', $message );
	}

	/**
	 * Whether a wp_remote_* response is a dropped/half-open reused keep-alive connection
	 * (the server or a proxy closed an idle pooled socket). Retrying on a fresh
	 * connection fixes these, but only for requests that are safe to re-send.
	 *
	 * @param mixed $response Return value from wp_remote_*.
	 * @return bool
	 */
	private function is_stale_reuse_failure( $response ) {
		if ( ! is_wp_error( $response ) ) {
			return false;
		}
		$message = (string) $response->get_error_message();
		return 1 === preg_match( '/cURL error (?:52|56)\b/i', $message )
			|| 1 === preg_match( '/Empty reply from server|Recv failure|Send failure|Connection reset by peer|server hung up|GnuTLS recv error/i', $message );
	}

	/**
	 * Mark the current response as non-cacheable after a Spark transport failure.
	 *
	 * When a Spark call times out or the connection fails, widgets fall back to the
	 * "temporarily unavailable" message on an otherwise normal HTTP 200 page. Without
	 * this, a page-cache plugin, the host (e.g. WP Engine), or a CDN (e.g. Cloudflare)
	 * can cache that page and serve the transient failure to every visitor for minutes.
	 *
	 * Only called for transport failures (http_timeout / http_error), never for
	 * API-level errors such as 1010/1015, which arrive as normal JSON responses.
	 *
	 * @return void
	 */
	private static function mark_response_uncacheable() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		if ( ! apply_filters( 'flexmls_spark_nocache_on_failure', true ) ) {
			return;
		}

		// Honored by WP Engine's full-page cache and common page-cache plugins when
		// they finalise the request's output buffer at the end of the request.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		// If output has not started (e.g. a page-cache plugin is buffering the page),
		// emit no-cache headers for the origin and any CDN that honors them. Guarded
		// so we never trigger a "headers already sent" warning once the body renders.
		if ( ! headers_sent() && function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
	}

	/**
	 * Shared cURL handle used to pool connections across the plugin's Spark requests.
	 *
	 * Returns null (reuse disabled, unchanged behaviour) when the
	 * flexmls_spark_reuse_connections filter is false, when WordPress will not use
	 * cURL for the request, or when the cURL/PHP build is too old to share connections.
	 *
	 * @return \CurlShareHandle|\CurlSharePersistentHandle|resource|null
	 */
	private static function connection_pool() {
		static $share = false; // false = not yet initialised; null = unavailable.

		if ( ! apply_filters( 'flexmls_spark_reuse_connections', true ) ) {
			return null;
		}
		if ( ! self::wordpress_uses_curl() || ! defined( 'CURL_LOCK_DATA_CONNECT' ) ) {
			return null;
		}
		if ( false !== $share ) {
			return $share;
		}

		$shared = array( CURL_LOCK_DATA_CONNECT, CURL_LOCK_DATA_DNS );
		if ( function_exists( 'curl_share_init_persistent' ) ) {
			// PHP 8.5+: the handle survives between requests in the same worker,
			// so connections can be reused across page loads, not just within one.
			$share = curl_share_init_persistent( $shared );
		} elseif ( function_exists( 'curl_share_init' ) && function_exists( 'curl_share_setopt' ) ) {
			$share = curl_share_init();
			foreach ( $shared as $data ) {
				curl_share_setopt( $share, CURLSHOPT_SHARE, $data );
			}
		} else {
			$share = null;
		}

		return $share;
	}

	/**
	 * Whether WordPress will use its cURL transport for an outbound request.
	 *
	 * Mirrors the checks in \WpOrg\Requests\Transport\Curl::test(). When this is
	 * false WordPress falls back to fsockopen, which cannot reuse connections and
	 * would hang on a keep-alive header, so connection reuse must stay off.
	 *
	 * @return bool
	 */
	private static function wordpress_uses_curl() {
		if ( ! function_exists( 'curl_init' ) || ! function_exists( 'curl_exec' ) || ! function_exists( 'curl_version' ) ) {
			return false;
		}
		$version = curl_version();
		return is_array( $version ) && isset( $version['features'] ) && ( CURL_VERSION_SSL & $version['features'] );
	}

	/**
	 * Constructor for the Core class.
	 *
	 * This initializes the Core class with the necessary API base URL, API version, plugin version, and API headers.
	 *
	 * Example usage:
	 * $core = new Core();
	 */
	public function __construct() {
		$this->api_base       = FMC_API_BASE;
		$this->api_version    = FMC_API_VERSION;
		$this->plugin_version = FMC_PLUGIN_VERSION;
		$this->user_agent 	  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : null;
		$this->user_ip		  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null;

		$this->last_error_code = null;
		$this->last_error_mess = null;

		$this->api_headers    = array(
			'Accept-Encoding'       => 'gzip,deflate',
			'Content-Type'          => 'application/json',
			'User-Agent'            => 'FlexMLS WordPress Plugin/' . $this->api_version,
			'X-SparkApi-User-Agent' => 'flexmls-WordPress-Plugin/' . $this->plugin_version,
			'X-WP-User-Agent' 		=> $this->user_agent,
			'X-User-IP-Address'		=> $this->user_ip
		);

		// Keep the connection open for reuse only when the shared cURL pool is active.
		// Without the pool (e.g. no cURL / fsockopen transport) WordPress sends
		// "Connection: close"; forcing keep-alive there would stall every request.
		if ( null !== self::connection_pool() ) {
			$this->api_headers['Connection'] = 'keep-alive';
		}
	}

	/**
	 * Display an admin notice for API connection error.
	 *
	 * This function displays an error notice in the WordPress admin area when there is an error connecting to the Flexmls IDX API.
	 * It provides a link to the support page for further assistance.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->admin_notices_api_connection_error();
	 */
	public function admin_notices_api_connection_error() {
		echo '<div class="notice notice-error">';
		\FlexMLS\Admin\ApiMessages::echo_admin_api_error_notice( $this->last_error_code, $this->last_error_mess, false );
		echo '</div>';
	}

	/**
	 * Clear cache.
	 *
	 * This function clears the cache by deleting transient options related to Flexmls IDX API.
	 * It uses WordPress Transients API for compatibility with object caching systems (Memcached/Redis).
	 * It also generates a new authentication token and stores it in the cache.
	 *
	 * @param bool $force Whether to force clear the cache or not.
	 *
	 * @return bool True on successful cache clearance, false otherwise.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->clear_cache();  // Clears the cache
	 * $core->clear_cache(true);  // Clears the cache and forces cache clearance
	 */
	public function clear_cache( $force = false ) {
		// Clear FMC widget cache transients using the existing tracker
		$cache_tracker = get_transient( 'fmc_cache_tracker' );
		if ( is_array( $cache_tracker ) ) {
			foreach ( $cache_tracker as $cache_item_name => $value ) {
				delete_transient( 'fmc_cache_' . $cache_item_name );
			}
			// Clear the tracker itself
			delete_transient( 'fmc_cache_tracker' );
		}
		// Also use pattern-based deletion as fallback
		$this->delete_transients_by_pattern( 'fmc_cache_' );

		if ( $force ) {
			// Force clear all flexmls_query transients
			$this->delete_transients_by_pattern( 'flexmls_query_' );
			delete_option( 'fmc_db_cache_key' );
		} else {
			// Only clear expired flexmls_query transients
			// WordPress handles expiration automatically, but we can clean up tracked ones
			$this->cleanup_expired_transients( 'flexmls_query_' );
		}

		// Periodically clean up the tracking array to remove orphaned entries
		// This helps prevent the tracking array from growing indefinitely
		$this->cleanup_tracking_array();

		// Manual/forced clear may drop the session. Hourly cleanup must not
		// delete a still-valid AuthToken (avoids a site-wide /session stampede).
		if ( $force ) {
			delete_transient( 'flexmls_auth_token' );
			if ( ! \FlexMLS\Admin\ConnectionPause::should_skip_clear_cache_token_refresh() ) {
				$this->generate_auth_token( 'auto' );
			}
		} else {
			$existing = get_transient( 'flexmls_auth_token' );
			if ( ! $this->cached_auth_token_is_usable( $existing ) ) {
				delete_transient( 'flexmls_auth_token' );
				if ( ! \FlexMLS\Admin\ConnectionPause::should_skip_clear_cache_token_refresh() ) {
					$this->generate_auth_token( 'auto' );
				}
			}
		}
		return true;
	}

	/**
	 * Persist the tracked-transients map without autoloading it.
	 *
	 * @param array $tracked_transients Map of transient name => pattern.
	 * @return bool
	 */
	private function update_tracked_transients_option( $tracked_transients ) {
		return update_option( self::TRACKED_TRANSIENTS_OPTION, $tracked_transients, false );
	}

	/**
	 * Delete transients by pattern using WordPress Transients API.
	 *
	 * This method is compatible with object caching systems (Memcached/Redis).
	 * It uses a tracking system to store transient names for bulk operations.
	 *
	 * @param string $pattern The transient name pattern to match (without 'transient_' prefix).
	 * @return int Number of transients deleted.
	 */
	private function delete_transients_by_pattern( $pattern ) {
		$tracked_transients = get_option( self::TRACKED_TRANSIENTS_OPTION, array() );
		$deleted_count     = 0;

		if ( ! is_array( $tracked_transients ) ) {
			$tracked_transients = array();
		}

		// Delete tracked transients matching the pattern
		foreach ( $tracked_transients as $transient_name => $transient_pattern ) {
			if ( strpos( $transient_name, $pattern ) === 0 ) {
				delete_transient( $transient_name );
				unset( $tracked_transients[ $transient_name ] );
				$deleted_count++;
			}
		}

		// Update the tracking option
		if ( $deleted_count > 0 ) {
			$this->update_tracked_transients_option( $tracked_transients );
		}

		// Fallback: If we're not using object cache, we can still query the database
		// This is a safety net for sites not using persistent object caching
		if ( ! wp_using_ext_object_cache() ) {
			global $wpdb;
			$transient_query = "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s LIMIT 250";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $transient_query is a fixed string with %s placeholders, passed to $wpdb->prepare() on the next line.
			$prepared_query  = $wpdb->prepare( $transient_query, '_transient_' . $wpdb->esc_like( $pattern ) . '%', '_transient_timeout_' . $wpdb->esc_like( $pattern ) . '%' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $prepared_query was just built by $wpdb->prepare() above.
			$wpdb->query( $prepared_query );
		}

		return $deleted_count;
	}

	/**
	 * Clean up expired transients.
	 *
	 * WordPress automatically handles transient expiration, but this method
	 * helps clean up tracked transients that may have expired.
	 *
	 * @param string $pattern The transient name pattern to match.
	 * @return int Number of expired transients cleaned up.
	 */
	private function cleanup_expired_transients( $pattern ) {
		$tracked_transients = get_option( self::TRACKED_TRANSIENTS_OPTION, array() );
		$cleaned_count      = 0;

		if ( ! is_array( $tracked_transients ) ) {
			$tracked_transients = array();
		}

		// Check each tracked transient and remove if expired (object-cache installs rely on the tracker)
		foreach ( $tracked_transients as $transient_name => $transient_pattern ) {
			if ( strpos( $transient_name, $pattern ) === 0 ) {
				// Try to get the transient - if it returns false, it's expired or doesn't exist
				$value = get_transient( $transient_name );
				if ( false === $value ) {
					// Transient is expired or doesn't exist, remove from tracking
					unset( $tracked_transients[ $transient_name ] );
					$cleaned_count++;
				}
			}
		}

		// Update the tracking option if we cleaned anything
		if ( $cleaned_count > 0 ) {
			$this->update_tracked_transients_option( $tracked_transients );
		}

		// Fallback for non-object-cache environments: clean up expired transients from database
		if ( ! wp_using_ext_object_cache() ) {
			global $wpdb;
			$sql = "DELETE a, b FROM $wpdb->options a, $wpdb->options b
                WHERE a.option_name LIKE %s
                AND a.option_name NOT LIKE %s
                AND b.option_name = CONCAT( '_transient_timeout_', SUBSTRING( a.option_name, 12 ) )
                AND b.option_value < %d";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is a fixed string with %s/%d placeholders, passed to $wpdb->prepare() here.
			$wpdb->query( $wpdb->prepare( $sql, $wpdb->esc_like( '_transient_' . $pattern ) . '%', $wpdb->esc_like( '_transient_timeout_' . $pattern ) . '%', time() ) );
		}

		return $cleaned_count;
	}

	/**
	 * Track a transient name for later bulk operations.
	 *
	 * Only used when an external object cache is active (no SQL LIKE over options).
	 * Without object cache, pattern deletes use direct SQL and skip this option entirely.
	 *
	 * @param string $transient_name The full transient name (without 'transient_' prefix).
	 * @param string $pattern The pattern this transient belongs to (for grouping).
	 * @return void
	 */
	public function track_transient( $transient_name, $pattern = 'flexmls_query_' ) {
		if ( ! wp_using_ext_object_cache() ) {
			return;
		}

		$tracked_transients = get_option( self::TRACKED_TRANSIENTS_OPTION, array() );

		if ( ! is_array( $tracked_transients ) ) {
			$tracked_transients = array();
		}

		// Store the transient name with its pattern for easy lookup
		$tracked_transients[ $transient_name ] = $pattern;

		// Limit the size of the tracking array to prevent it from growing too large
		// Keep only the most recent 1000 transients
		if ( count( $tracked_transients ) > 1000 ) {
			// Remove oldest entries (simple FIFO approach)
			$tracked_transients = array_slice( $tracked_transients, -1000, null, true );
		}

		$this->update_tracked_transients_option( $tracked_transients );
	}

	/**
	 * Clean up the tracking array by removing entries for transients that no longer exist.
	 *
	 * This helps prevent the tracking array from growing indefinitely and
	 * removes orphaned entries that reference expired or deleted transients.
	 *
	 * @return int Number of orphaned entries removed.
	 */
	private function cleanup_tracking_array() {
		if ( ! wp_using_ext_object_cache() ) {
			return 0;
		}

		$tracked_transients = get_option( self::TRACKED_TRANSIENTS_OPTION, array() );
		$cleaned_count      = 0;

		if ( ! is_array( $tracked_transients ) || empty( $tracked_transients ) ) {
			return 0;
		}

		// Sample a subset of tracked transients to check (to avoid performance issues)
		// Check up to 100 entries per cleanup cycle
		$sample_size = min( 100, count( $tracked_transients ) );
		$sample_keys = array_slice( array_keys( $tracked_transients ), 0, $sample_size, true );

		foreach ( $sample_keys as $transient_name ) {
			// Check if the transient still exists
			$value = get_transient( $transient_name );
			if ( false === $value ) {
				// Transient doesn't exist or is expired, remove from tracking
				unset( $tracked_transients[ $transient_name ] );
				$cleaned_count++;
			}
		}

		// Update the tracking option if we cleaned anything
		if ( $cleaned_count > 0 ) {
			$this->update_tracked_transients_option( $tracked_transients );
		}

		return $cleaned_count;
	}

	/**
	 * Drop auth-failure / connection-pause state only when it exists.
	 *
	 * The cached-token path used to call delete_transient/delete_option on every
	 * generate_auth_token() hit (dozens of times per IDX page). Skip no-op deletes.
	 * Runs the presence check at most once per request.
	 *
	 * @return void
	 */
	private function clear_auth_recovery_state_if_present() {
		static $checked = false;
		if ( $checked ) {
			return;
		}
		$checked = true;

		if ( false !== get_transient( 'flexmls_auth_failures_timestamps' ) ) {
			delete_transient( 'flexmls_auth_failures_timestamps' );
		}
		\FlexMLS\Admin\ConnectionPause::clear_state();
	}

	/**
	 * Generate authentication token.
	 *
	 * @param string $context 'auto' respects cool-down; 'manual' forces one session POST (Retry connection button).
	 *
	 * @return array|bool The generated authentication token on success, false on failure.
	 */
	public function generate_auth_token( $context = 'auto' ) {
		$auth_token = get_transient( 'flexmls_auth_token' );
		if ( $auth_token ) {
			if ( $this->cached_auth_token_is_usable( $auth_token ) ) {
				$this->clear_auth_recovery_state_if_present();
				return $auth_token;
			}
			// Corrupt or expired cached session — force a new /session.
			delete_transient( 'flexmls_auth_token' );
		}

		// A transport call already failed this request. Don't retry the network on every
		// widget; fail fast. Manual actions (Retry / Test Connection) still try.
		if ( 'auto' === $context && self::$transport_failing ) {
			$this->last_error_code = self::ERROR_HTTP_TIMEOUT;
			if ( null === $this->last_error_mess || '' === (string) $this->last_error_mess ) {
				$this->last_error_mess = __( 'Could not connect to the Flexmls API.', 'fmcdomain' );
			}
			return false;
		}

		if ( \FlexMLS\Admin\ConnectionPause::should_block_auto_session( $context ) ) {
			\FlexMLS\Admin\ConnectionPause::sync_last_error_to_core( $this );
			return false;
		}

		$options = get_option( 'fmc_settings' );
		if ( ! $this->valid_api_credentials( $options ) ) {
			return false;
		}

		$lock_key  = 'flexmls_auth_token_lock';
		$have_lock = $this->try_acquire_lock(
			$lock_key,
			self::AUTH_LOCK_TTL,
			self::AUTH_LOCK_WAIT_MS,
			self::AUTH_LOCK_MAX_AGE
		);

		if ( ! $have_lock ) {
			$auth_token = $this->wait_for_value_or_transport_failure( 'flexmls_auth_token', self::AUTH_POLL_MAX_WAIT );
			if ( is_array( $auth_token ) && $this->cached_auth_token_is_usable( $auth_token ) ) {
				return $auth_token;
			}
			// Holder finished without a usable token (transport failure or gave up).
			// Surface a fast failure instead of hanging and launching another /session.
			$this->last_error_code = self::ERROR_HTTP_TIMEOUT;
			if ( null === $this->last_error_mess || '' === (string) $this->last_error_mess ) {
				$this->last_error_mess = __( 'Could not connect to the Flexmls API.', 'fmcdomain' );
			}
			self::mark_response_uncacheable();
			return false;
		}

		$failures_timestamps = get_transient( 'flexmls_auth_failures_timestamps' ) ?: array();

		try {
			$params   = $this->generate_security_params( $options );
			$url      = sprintf( 'https://%s/%s/session?%s', $this->api_base, $this->api_version, build_query( $params ) );
			$response = $this->with_spark_http_timeouts(
				function () use ( $url ) {
					return wp_remote_post(
						$url,
						array(
							'headers' => $this->api_headers,
							'timeout' => self::HTTP_TIMEOUT,
						)
					);
				},
				true // Creating a session is safe to resend if a pooled connection was stale.
			);

			if ( is_wp_error( $response ) ) {
				$classified = $this->apply_http_wp_error( $response );
				$this->note_transport_failure();
				self::mark_response_uncacheable();
				\FlexMLS\Admin\ConnectionPause::after_session_failure( 0, null, $classified['message'], $failures_timestamps, null );
				return false;
			}

			$http_code          = (int) wp_remote_retrieve_response_code( $response );
			$decoded_response = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( $this->is_valid_response( $decoded_response ) ) {
				$auth_token = $decoded_response;
				set_transient( 'flexmls_auth_token', $auth_token, $this->auth_token_cache_ttl( $auth_token ) );
				delete_transient( 'flexmls_auth_failures_timestamps' );
				$this->note_transport_success();
				\FlexMLS\Admin\ConnectionPause::clear_state();
				$this->release_lock( $lock_key );
				return $auth_token;
			}

			$this->last_error_code = null;
			$this->last_error_mess = null;
			if ( is_array( $decoded_response ) && isset( $decoded_response['D'] ) ) {
				if ( isset( $decoded_response['D']['Code'] ) ) {
					$this->last_error_code = $decoded_response['D']['Code'];
				}
				if ( isset( $decoded_response['D']['Message'] ) ) {
					$this->last_error_mess = $decoded_response['D']['Message'];
				}
			}
			if ( null === $this->last_error_mess || '' === $this->last_error_mess ) {
				$this->last_error_mess = $http_code > 0
					? sprintf(
						/* translators: %d: HTTP status code */
						__( 'HTTP %d', 'fmcdomain' ),
						$http_code
					)
					: __( 'Invalid response from API.', 'fmcdomain' );
			}

			\FlexMLS\Admin\ConnectionPause::after_session_failure(
				$http_code,
				is_array( $decoded_response ) ? $decoded_response : null,
				'',
				$failures_timestamps,
				$response
			);
		} finally {
			$this->release_lock( $lock_key );
		}

		return false;
	}

	/**
	 * Check if API credentials are valid.
	 *
	 * This function checks if the API credentials are valid by verifying the presence and non-emptiness of the API key and API secret.
	 *
	 * @param array $options The API credentials options.
	 *
	 * @return bool True if the API credentials are valid, false otherwise.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $options = get_option( 'fmc_settings' );
	 * $core->valid_api_credentials( $options );  // Returns true or false
	 */
	private function valid_api_credentials( $options ) {
		return isset( $options['api_key'], $options['api_secret'] ) && ! empty( $options['api_key'] ) && ! empty( $options['api_secret'] );
	}

	/**
	 * Generate security parameters.
	 *
	 * This function generates the security parameters required for API requests.
	 * It generates the security string by concatenating the API secret, 'ApiKey', and API key.
	 * It returns an array of security parameters including the API key and the security signature.
	 *
	 * @param array $options The API credentials options.
	 *
	 * @return array The generated security parameters.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $options = get_option( 'fmc_settings' );
	 * $core->generate_security_params( $options );  // Returns an array of security parameters
	 */
	private function generate_security_params( $options ) {
		$security_string = md5( $options['api_secret'] . 'ApiKey' . $options['api_key'] );
		return array(
			'ApiKey' => $options['api_key'],
			'ApiSig' => $security_string,
		);
	}

	/**
	 * Check if API response is valid.
	 *
	 * This function checks if the API response is valid by verifying the presence of the 'D' key in the response array
	 * and the 'Success' key in the 'D' array with a value of true.
	 *
	 * @param array $response The API response array.
	 *
	 * @return bool True if the API response is valid, false otherwise.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $response = json_decode( wp_remote_retrieve_body( $response ), true );
	 * $core->is_valid_response( $response );  // Returns true or false
	 */
	private function is_valid_response( $response ) {
		return is_array( $response ) && isset( $response['D']['Success'] ) && true === wp_validate_boolean( $response['D']['Success'] );
	}

	/**
	 * Whether a cached session payload still has a usable AuthToken.
	 *
	 * @param mixed $auth_token Value from the flexmls_auth_token transient.
	 * @return bool
	 */
	private function cached_auth_token_is_usable( $auth_token ) {
		if ( ! is_array( $auth_token ) ) {
			return false;
		}
		$token = '';
		if ( isset( $auth_token['D']['Results'][0]['AuthToken'] ) ) {
			$token = (string) $auth_token['D']['Results'][0]['AuthToken'];
		}
		if ( '' === $token ) {
			return false;
		}
		if ( isset( $auth_token['D']['Results'][0]['Expires'] ) ) {
			$expires = strtotime( (string) $auth_token['D']['Results'][0]['Expires'] );
			if ( false !== $expires && $expires <= time() ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * How long to keep flexmls_auth_token in the object cache.
	 *
	 * Spark sessions can last up to 24h but idle-out around 60m. Cache until
	 * Spark Expires (minus a small safety margin), capped under the idle window
	 * so we refresh before Spark silently drops the session.
	 *
	 * @param array $auth_token Session payload from POST /session.
	 * @return int TTL in seconds.
	 */
	private function auth_token_cache_ttl( $auth_token ) {
		$max_ttl     = 50 * MINUTE_IN_SECONDS;
		$safety_secs = MINUTE_IN_SECONDS;
		$expires     = 0;
		if ( is_array( $auth_token ) && isset( $auth_token['D']['Results'][0]['Expires'] ) ) {
			$parsed = strtotime( (string) $auth_token['D']['Results'][0]['Expires'] );
			if ( false !== $parsed ) {
				$expires = $parsed;
			}
		}
		if ( $expires > 0 ) {
			$until = $expires - time() - $safety_secs;
			if ( $until > 0 ) {
				return max( MINUTE_IN_SECONDS, min( $max_ttl, $until ) );
			}
		}
		return $max_ttl;
	}

	/**
	 * Whether an API failure should clear the cached AuthToken and retry once.
	 *
	 * Spark typically returns 1020 for expired sessions, but other auth/session
	 * failures historically left a dead token cached until manual clear.
	 * Do not refresh on permanent credential failures (1010 / 1015).
	 *
	 * @param mixed $json Decoded API response.
	 * @return bool
	 */
	protected function response_requires_auth_token_refresh( $json ) {
		if ( ! is_array( $json ) || ! isset( $json['D'] ) || ! is_array( $json['D'] ) ) {
			return false;
		}
		$d = $json['D'];
		if ( isset( $d['Success'] ) && wp_validate_boolean( $d['Success'] ) ) {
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

	/**
	 * Get the first result from the API response.
	 *
	 * This function retrieves the first result from the API response.
	 * It checks if the response is successful and if there are any results.
	 * If the response is successful and there are results, it returns the first result.
	 * If the response is not successful or there are no results, it returns null or false accordingly.
	 *
	 * @param array $response The API response array.
	 *
	 * @return mixed|null|false The first result from the API response, null if there are no results, false if the response is not successful.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $response = json_decode( wp_remote_retrieve_body( $response ), true );
	 * $core->get_first_result( $response );  // Returns the first result, null, or false
	 */
	public function get_first_result( $response ) {
		if ( ! isset( $response['success'] ) || ! $response['success'] ) {
			return false;
		}

		if ( empty( $response['results'] ) ) {
			return null;
		}

		return $response['results'][0];
	}

	/**
	 * Get all results from the API response.
	 *
	 * This function retrieves all results from the API response.
	 * It checks if the response is successful and if there are any results.
	 * If the response is successful and there are results, it returns all the results.
	 * If the response is not successful or there are no results, it returns false.
	 *
	 * @param array $response The API response array.
	 *
	 * @return array|false All results from the API response, false if the response is not successful.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $response = json_decode( wp_remote_retrieve_body( $response ), true );
	 * $core->get_all_results( $response );  // Returns all results or false
	 */
	public function get_all_results( $response = array() ) {
		if ( ! isset( $response['success'] ) || ! $response['success'] ) {
			return false;
		}

		return $response['results'];
	}

	/**
	 * Get data from API and process the response.
	 *
	 * This function makes an API call to the Flexmls IDX API, retrieves the response, and processes it.
	 * It takes the HTTP method, service, cache time, parameters, post data, and retry flag as input.
	 * It returns an array containing the success status and the results from the API response.
	 *
	 * @param string $method      The HTTP method for the API call.
	 * @param string $service     The service endpoint for the API call.
	 * @param int    $cache_time  The cache time for the API response.
	 * @param array  $params      The parameters for the API call.
	 * @param mixed  $post_data   The post data for the API call.
	 * @param bool   $a_retry     Whether to retry the API call or not.
	 *
	 * @return array The API response containing the success status and the results.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->get_from_api( 'GET', 'service', 3600, array( 'param1' => 'value1', 'param2' => 'value2' ), null, false );
	 */
	public function get_from_api( $method, $service, $cache_time = 0, $params = array(), $post_data = null, $a_retry = false ) {
		$json = $this->make_api_call( $method, $service, $cache_time, $params, $post_data, $a_retry );

		// Initialize the return data.
		$response_data = array(
			'success' => false,
		);

		// Check the existence of 'D' key in the response.
		if ( isset( $json['D'] ) ) {
			$data = $json['D'];

			// Process error details.
			$this->process_error_details( $data, $response_data );

			// Process pagination details.
			$this->process_pagination_details( $data );

			// Process success data.
			if ( true === wp_validate_boolean( $data['Success'] ) ) {
				$response_data['success'] = true;
				$response_data['results'] = $data['Results'];
			}
		}

		return $response_data;
	}

	/**
	 * Process the error details from the API response.
	 *
	 * This function processes the error details from the API response and stores them in the return array.
	 * It retrieves the error code and message from the response and stores them in the return array.
	 *
	 * @param array $data   The API response data.
	 * @param array $response_data The return array to store the error details.
	 *
	 * @return void
	 *
	 * Example usage:
	 * $core = new Core();
	 * $response = json_decode( wp_remote_retrieve_body( $response ), true );
	 * $core->process_error_details( $response['D'], $response_data );
	 */
	protected function process_error_details( $data, &$response_data ) {
		if ( isset( $data['Code'] ) ) {
			$this->last_error_code     = $data['Code'];
			$response_data['api_code'] = $data['Code'];
		}

		if ( isset( $data['Message'] ) ) {
			$this->last_error_mess        = $data['Message'];
			$response_data['api_message'] = $data['Message'];
		}
	}

	/**
	 * Process the pagination details from the API response.
	 *
	 * This function processes the pagination details from the API response and updates the corresponding class properties.
	 * It retrieves the pagination details such as total rows, page size, total pages, and current page from the response.
	 *
	 * @param array $data The API response data.
	 *
	 * @return void
	 *
	 * Example usage:
	 * $core = new Core();
	 * $response = json_decode( wp_remote_retrieve_body( $response ), true );
	 * $core->process_pagination_details( $response['D'] );
	 */
	protected function process_pagination_details( $data ) {
		if ( isset( $data['Pagination'] ) ) {
			$pagination = $data['Pagination'];

			$this->last_count   = $pagination['TotalRows'] ?? null;
			$this->page_size    = $pagination['PageSize'] ?? null;
			$this->total_pages  = $pagination['TotalPages'] ?? null;
			$this->current_page = $pagination['CurrentPage'] ?? null;
		} else {
			$this->last_count   = null;
			$this->page_size    = null;
			$this->total_pages  = null;
			$this->current_page = null;
		}
	}

	/**
	 * Check if a value is not blank or restricted.
	 *
	 * This function checks if a value is not blank or restricted.
	 * It is a placeholder function and should be replaced with the actual implementation.
	 *
	 * @param mixed $val The value to check.
	 *
	 * @return bool The result of the check.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->is_not_blank_or_restricted( $value );  // Returns true or false
	 */
	public function is_not_blank_or_restricted( $val ) {
		// Need to find back references and delete them.
		// This temporary placeholder is so nothing breaks in the interim.
		// It should be removed and references should be to the Formatter class.
		return \FlexMLS\Admin\Formatter::is_not_blank_or_restricted( $val );
	}

	/**
	 * Make an API call.
	 *
	 * This function makes an API call to the Flexmls IDX API.
	 * It prepares the request object, signs the request, and executes the request.
	 * It returns the API response in JSON format.
	 *
	 * @param string $method      The HTTP method for the API call.
	 * @param string $service     The service endpoint for the API call.
	 * @param int    $cache_time  The cache time for the API response.
	 * @param array  $params      The parameters for the API call.
	 * @param mixed  $post_data   The post data for the API call.
	 * @param bool   $a_retry     Whether to retry the API call or not.
	 *
	 * @return array The API response in JSON format.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->make_api_call( 'GET', 'service', 3600, array( 'param1' => 'value1', 'param2' => 'value2' ), null, false );
	 */
	public function make_api_call( $method, $service, $cache_time = 0, $params = array(), $post_data = null, $a_retry = false ) {
		// Account / entitlement / 1015 pause before using a cached session token.
		\FlexMLS\Admin\ApiMessages::ensure_spark_account_bootstrap();

		// Cache-first: serve a cached GET before requiring a session. The cache key
		// excludes AuthToken/ApiSig (see get_transient_name), so it's session-independent.
		// This keeps cached widgets working when a session or transport call is failing.
		// Still skipped for a missing-WordPressIdx subscription, which must not serve.
		if ( 'GET' === strtoupper( (string) $method ) && 'session' !== $service
			&& ! \FlexMLS\Admin\ApiMessages::is_spark_api_blocked_missing_wordpress_idx_subscription( $service, $method ) ) {
			$probe  = $this->prepare_request( $method, $service, $cache_time, $params, $post_data );
			$cached = get_transient( 'flexmls_query_' . $probe['transient_name'] );
			if ( false !== $cached && '' !== $cached ) {
				return $cached;
			}
		}

		// Try generating auth token only once.
		$auth_token_generated = $this->generate_auth_token();

		if ( ! $auth_token_generated ) {
			$failure = array( 'Success' => false );
			if ( null !== $this->last_error_code && '' !== (string) $this->last_error_code ) {
				$failure['Code'] = $this->last_error_code;
			}
			if ( null !== $this->last_error_mess && '' !== (string) $this->last_error_mess ) {
				$failure['Message'] = $this->last_error_mess;
			}
			return array( 'D' => $failure );
		}

		// Create the request object.
		$request = $this->prepare_request( $method, $service, $cache_time, $params, $post_data );
		if ( 'session' === $request['service'] ) {
			return $auth_token_generated;  // Return result from previously generated auth token.
		}

		if ( \FlexMLS\Admin\ApiMessages::is_spark_api_blocked_missing_wordpress_idx_subscription( $request['service'], $method ) ) {
			return array( 'D' => array( 'Success' => false ) );
		}

		// Attempt to retrieve cached result (single-flight: only one request fetches per key).
		$transient_name = 'flexmls_query_' . $request['transient_name'];
		$json           = get_transient( $transient_name );
		if ( false === wp_validate_boolean( $json ) ) {
			$query_lock_key = 'flexmls_query_lock_' . $request['transient_name'];
			$have_lock      = $this->try_acquire_lock(
				$query_lock_key,
				self::QUERY_LOCK_TTL,
				self::QUERY_LOCK_WAIT_MS,
				self::QUERY_LOCK_MAX_AGE
			);

			if ( ! $have_lock ) {
				$json = $this->wait_for_value_or_transport_failure( $transient_name, self::QUERY_POLL_MAX_WAIT );
				if ( false !== $json && '' !== $json ) {
					return $json;
				}
				// If the network is already failing this request, don't pile on another
				// call; surface a fast transport failure.
				if ( self::$transport_failing ) {
					return array(
						'D' => array(
							'Success' => false,
							'Code'    => self::ERROR_HTTP_TIMEOUT,
							'Message' => (string) $this->last_error_mess,
						),
						'http_code' => 0,
					);
				}
				// Lock holder may have failed for a non-transport reason; fetch ourselves.
				$json = $this->execute_request( $request, $post_data );
			} else {
				try {
					$json = $this->execute_request( $request, $post_data );
				} finally {
					$this->release_lock( $query_lock_key );
				}
			}

			if ( ! $a_retry && $this->response_requires_auth_token_refresh( $json ) ) {
				if ( ! \FlexMLS\Admin\ConnectionPause::should_block_auto_token_refresh() ) {
					delete_transient( 'flexmls_auth_token' );
					if ( $this->generate_auth_token( 'auto' ) ) {
						$json = $this->make_api_call( $method, $service, 0, $params, $post_data, true );
					}
				}
			}
		}

		return $json;
	}

	/**
	 * Prepare the request object.
	 *
	 * This function prepares the request object for making an API call.
	 * It sets the cache duration, method, parameters, post data, and service in the request object.
	 * It also signs the request.
	 *
	 * @param string $method      The HTTP method for the API call.
	 * @param string $service     The service endpoint for the API call.
	 * @param int    $cache_time  The cache time for the API response.
	 * @param array  $params      The parameters for the API call.
	 * @param mixed  $post_data   The post data for the API call.
	 *
	 * @return array The prepared request object.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->prepare_request( 'GET', 'service', 3600, array( 'param1' => 'value1', 'param2' => 'value2' ), null );
	 */
	protected function prepare_request( $method, $service, $cache_time, $params, $post_data ) {
		$seconds_to_cache = $this->parse_cache_time( $cache_time );
		$method           = sanitize_text_field( $method );

		$request = array(
			'cache_duration' => $seconds_to_cache,
			'method'         => $method,
			'params'         => $params,
			'post_data'      => $post_data,
			'service'        => $service,
		);

		return $this->sign_request( $request );
	}

	/**
	 * Execute the request.
	 *
	 * This function executes the API request.
	 * It makes the HTTP request to the API endpoint and retrieves the response.
	 * It handles request errors and invalid JSON responses.
	 * It also caches the API response if the response is successful and the request is a GET request.
	 *
	 * @param array $request    The prepared request object.
	 * @param mixed $post_data  The post data for the API call.
	 *
	 * @return array The API response.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->execute_request( $request, $post_data );
	 */
	protected function execute_request( $request, $post_data ) {
		$url = sprintf(
			'https://%s/%s/%s?%s',
			$this->api_base,
			$this->api_version,
			$request['service'],
			$request['query_string']
		);

		$args = array(
			'method'  => $request['method'],
			'headers' => $this->api_headers,
			'body'    => $post_data,
			'timeout' => self::HTTP_TIMEOUT,
		);

		// Only idempotent GETs are safe to resend after a stale pooled connection;
		// a POST (e.g. a lead/contact submission) must not be silently repeated.
		$safe_to_resend = ( 'GET' === strtoupper( (string) $request['method'] ) );
		$response       = $this->with_spark_http_timeouts(
			function () use ( $url, $args ) {
				return wp_remote_request( $url, $args );
			},
			$safe_to_resend
		);

		// Handle request errors (timeouts, DNS, TLS, etc.).
		if ( is_wp_error( $response ) ) {
			$classified = $this->apply_http_wp_error( $response );
			$this->note_transport_failure();
			self::mark_response_uncacheable();
			add_action( 'admin_notices', array( $this, 'admin_notices_api_connection_error' ) );
			return array(
				'D' => array(
					'Success' => false,
					'Code'    => $classified['code'],
					'Message' => $classified['message'],
				),
				'http_code' => 0,
			);
		}

		// A real HTTP response means the connection succeeded; clear fast-fail state.
		$this->note_transport_success();

		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		// Handle invalid JSON.
		if ( ! is_array( $json ) ) {
			return array(
				'http_code' => wp_remote_retrieve_response_code( $response ),
				'body'      => $json,
			);
		}

		// Key/account disabled: drop cached session so wp-admin re-checks and can show 1010/1015 from session.
		if ( isset( $json['D']['Success'] ) && ! wp_validate_boolean( $json['D']['Success'] ) && isset( $json['D']['Code'] ) ) {
			$err_code = (int) $json['D']['Code'];
			if ( 1010 === $err_code || 1015 === $err_code ) {
				delete_transient( 'flexmls_auth_token' );
			}
		}

		// Handle valid JSON.
		if ( isset( $json['D']['Success'] ) && $json['D']['Success'] && 'GET' === strtoupper( $request['method'] ) ) {
			$transient_name = 'flexmls_query_' . $request['transient_name'];
			set_transient( $transient_name, $json, $request['cache_duration'] );
			// Track this transient for later bulk operations (compatible with object caching)
			$this->track_transient( $transient_name, 'flexmls_query_' );
		}

		return $json;
	}

	/**
	 * Make the request body sendable.
	 *
	 * This function prepares the request body to be sent in the API call.
	 * It encodes the request data in JSON format.
	 *
	 * @param mixed $data The request data.
	 *
	 * @return string The sendable request body.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->make_sendable_body( $data );  // Returns the sendable request body
	 */
	public function make_sendable_body( $data ) {
		return wp_json_encode( array( 'D' => $data ) );
	}

	/**
	 * Parse cache time.
	 *
	 * This function parses the cache time value and returns the corresponding number of seconds.
	 * It is a placeholder function and should be replaced with the actual implementation.
	 *
	 * @param int $time_value The cache time value.
	 *
	 * @return int The number of seconds for the cache time.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->parse_cache_time( $time_value );  // Returns the number of seconds for the cache time
	 */
	public function parse_cache_time( $time_value = 0 ) {
		// Need to find back references and delete them.
		// This temporary placeholder is so nothing breaks in the interim.
		// It should be removed and references should be to the Formatter class.
		return \FlexMLS\Admin\Formatter::parse_cache_time( $time_value );
	}

	/**
	 * Parse location search string.
	 *
	 * This function parses the location search string and returns the parsed location.
	 * It is a placeholder function and should be replaced with the actual implementation.
	 *
	 * @param string $location The location search string.
	 *
	 * @return mixed The parsed location.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->parse_location_search_string( $location );  // Returns the parsed location
	 */
	public function parse_location_search_string( $location ) {
		// Need to find back references and delete them.
		// This temporary placeholder is so nothing breaks in the interim.
		// It should be removed and references should be to the Formatter class.
		return \FlexMLS\Admin\Formatter::parse_location_search_string( $location );
	}

	/**
	 * Return all results from the API response.
	 *
	 * This function returns all results from the API response.
	 * It is a helper function that calls the get_all_results() method.
	 *
	 * @param array $response The API response array.
	 *
	 * @return array|false All results from the API response, false if the response is not successful.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $response = json_decode( wp_remote_retrieve_body( $response ), true );
	 * $core->return_all_results( $response );  // Returns all results or false
	 */
	public function return_all_results( $response = array() ) {
		return $this->get_all_results( $response );
	}

	/**
	 * Sign the request.
	 *
	 * This function signs the request by generating the security signature and adding it to the request parameters.
	 * It also sets the transient name for caching the API response.
	 *
	 * @param array $request The prepared request object.
	 *
	 * @return array The signed request object.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->sign_request( $request );
	 */
	public function sign_request( $request ) {
		$options    = get_option( 'fmc_settings' );
		$auth_token = get_transient( 'flexmls_auth_token' );

		if ( ! is_array( $options ) ) {
			$options = array();
		}
		if ( ! is_array( $request ) ) {
			return $request;
		}

		$request['cacheable_query_string'] = build_query( $request['params'] );
		$params                            = $request['params'];

		$api_secret   = isset( $options['api_secret'] ) ? $options['api_secret'] : '';
		$api_key      = isset( $options['api_key'] ) ? $options['api_key'] : '';
		$security_string = $api_secret . 'ApiKey' . $api_key;

		$post_body       = $this->get_post_body( $request );
		$is_auth_request = ( 'session' === $request['service'] );

		if ( $is_auth_request ) {
			$params['ApiKey'] = $api_key;
		} else {
			$params           = $this->prepare_params_for_non_auth_request( $params, $auth_token );
			$security_string .= 'ServicePath' . rawurldecode( '/' . $this->api_version . '/' . $request['service'] );
			$security_string  = $this->build_security_string_from_params( $params, $security_string );
		}

		if ( $post_body ) {
			$security_string .= $post_body;
		}

		$params['ApiSig']          = md5( $security_string );
		$request['query_string']   = build_query( $params );
		$request['transient_name'] = $this->get_transient_name( $params, $request );

		return $request;
	}

	/**
	 * Get the post body for the request.
	 *
	 * This function retrieves the post body for the request.
	 * It is a helper function that checks if the request method is POST and if there is post data.
	 *
	 * @param array $request The prepared request object.
	 *
	 * @return string The post body for the request.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->get_post_body( $request );  // Returns the post body for the request
	 */
	private function get_post_body( $request ) {
		if ( 'POST' === $request['method'] && ! empty( $request['post_data'] ) ) {
			return $request['post_data'];
		}
		return '';
	}

	/**
	 * Prepare parameters for non-auth request.
	 *
	 * This function prepares the parameters for a non-authenticated request by adding the authentication token to the parameters.
	 *
	 * @param array $params           The parameters for the API call.
	 * @param array $auth_token       The authentication token.
	 *
	 * @return array The updated parameters for the API call.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->prepare_params_for_non_auth_request( $params, $security_string, $auth_token, $request );
	 */
	private function prepare_params_for_non_auth_request( $params, $auth_token ) {
		$params['AuthToken'] = '';
		if ( is_array( $auth_token ) && isset( $auth_token['D']['Results'][0]['AuthToken'] ) ) {
			$params['AuthToken'] = $auth_token['D']['Results'][0]['AuthToken'];
		}
		return $params;
	}

	/**
	 * Build the security string from the parameters.
	 *
	 * This function builds the security string from the parameters by sorting the parameters and concatenating their keys and values.
	 *
	 * @param array  $params           The parameters for the API call.
	 * @param string $security_string The security string for the API call.
	 *
	 * @return string The updated security string.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->build_security_string_from_params( $params, $security_string );
	 */
	private function build_security_string_from_params( $params, $security_string ) {
		ksort( $params );
		foreach ( $params as $key => $value ) {
			$value = ( !is_null($value) ) ? $value : '';
			$security_string .= $key . $value;
			$params[ $key ]   = rawurlencode( $value );
		}
		return $security_string;
	}

	/**
	 * Get the transient name for caching the API response.
	 *
	 * This function gets the transient name for caching the API response by removing the AuthToken and ApiSig parameters from the request parameters.
	 * It then generates a SHA1 hash from the remaining parameters.
	 *
	 * @param array $params  The parameters for the API call.
	 * @param array $request The prepared request object.
	 *
	 * @return string The transient name for caching the API response.
	 *
	 * Example usage:
	 * $core = new Core();
	 * $core->get_transient_name( $params, $request );  // Returns the transient name for caching the API response
	 */
	private function get_transient_name( $params, $request ) {
		unset( $params['AuthToken'], $params['ApiSig'] );
		$params[ $request['method'] ] = $request['service'];
		return sha1( build_query( $params ) );
	}
}
