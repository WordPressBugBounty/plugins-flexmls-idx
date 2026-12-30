<?php
namespace FlexMLS\Portal;

defined( 'ABSPATH' ) or die( 'This plugin requires WordPress' );

/**
 * Server-side storage for portal (OAuth) user sessions. (WP-1445)
 *
 * The browser only ever holds an opaque, random session id in the spark_oauth cookie
 * (HttpOnly, Secure, SameSite=Lax). The actual Spark OAuth tokens live in a custom DB
 * table, encrypted at rest, and are looked up by the SHA-256 hash of the session id — so
 * the raw session id is never written to the database, and a DB-only leak exposes neither
 * a usable session id nor usable tokens (decryption needs the site salts from wp-config).
 */
class SessionStore {

	/** Session lifetime, in seconds (30 days). */
	const SESSION_LIFETIME = 2592000;

	/** Re-issue the client session id when it is older than this (1 day). */
	const ROTATE_AFTER = 86400;

	/** Option tracking the installed schema version. */
	const DB_VERSION_OPTION = 'fmc_portal_sessions_db_version';

	/** Current schema version. Bump to trigger a dbDelta upgrade. */
	const DB_VERSION = 1;

	/**
	 * Fully-qualified sessions table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'fmc_portal_sessions';
	}

	/**
	 * Whether the sessions table has been created at the current schema version.
	 *
	 * @return bool
	 */
	public static function is_installed() {
		return (int) get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION;
	}

	/**
	 * Create or upgrade the sessions table. Safe to call repeatedly (dbDelta is idempotent).
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		if ( self::is_installed() ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_hash char(64) NOT NULL,
			payload text NOT NULL,
			created_at datetime NOT NULL,
			rotated_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_hash (session_hash),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Drop the sessions table and forget the schema version (plugin uninstall).
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;
		$table = self::table_name();
		// Table name is built from the trusted $wpdb->prefix, not user input.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Whether a cookie value looks like one of our session ids (64 lowercase hex chars).
	 *
	 * @param mixed $value
	 * @return bool
	 */
	public static function looks_like_session_id( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[a-f0-9]{64}$/', $value );
	}

	/**
	 * Persist a token payload and return the raw session id to place in the cookie.
	 *
	 * When $existing_id refers to a live session, it is updated in place (so a token refresh
	 * keeps the same session id); otherwise a brand-new session is created.
	 *
	 * @param array       $tokens      Token payload (access_token, last_token, refresh_token).
	 * @param string|null $existing_id Current raw session id from the cookie, if any.
	 * @return string|null Raw session id, or null if it could not be stored.
	 */
	public static function store( array $tokens, $existing_id = null ) {
		global $wpdb;

		self::install();
		if ( ! self::is_installed() ) {
			return null;
		}

		$encrypted = self::encrypt( wp_json_encode( $tokens ) );
		if ( null === $encrypted ) {
			return null;
		}

		$now     = time();
		$expires = $now + self::SESSION_LIFETIME;

		if ( self::looks_like_session_id( $existing_id ) ) {
			$updated = $wpdb->update(
				self::table_name(),
				array(
					'payload'    => $encrypted,
					'expires_at' => gmdate( 'Y-m-d H:i:s', $expires ),
				),
				array( 'session_hash' => self::hash( $existing_id ) ),
				array( '%s', '%s' ),
				array( '%s' )
			);
			if ( $updated ) {
				return $existing_id;
			}
		}

		$id = self::generate_id();
		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'session_hash' => self::hash( $id ),
				'payload'      => $encrypted,
				'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
				'rotated_at'   => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', $expires ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		return $inserted ? $id : null;
	}

	/**
	 * Load and decrypt the token payload for a raw session id.
	 *
	 * @param string $id Raw session id from the cookie.
	 * @return array|null Token payload, or null when missing/expired/undecryptable.
	 */
	public static function read( $id ) {
		global $wpdb;

		if ( ! self::is_installed() || ! self::looks_like_session_id( $id ) ) {
			return null;
		}

		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT payload, expires_at FROM {$table} WHERE session_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				self::hash( $id )
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		if ( strtotime( $row['expires_at'] . ' UTC' ) < time() ) {
			self::delete( $id );
			return null;
		}

		$json = self::decrypt( $row['payload'] );
		if ( null === $json ) {
			return null;
		}

		$tokens = json_decode( $json, true );
		return is_array( $tokens ) ? $tokens : null;
	}

	/**
	 * Re-issue a new session id for a live session when the current one is past its rotation
	 * age, also sliding the expiry forward. Returns the (possibly new) id to set in the cookie.
	 *
	 * @param string $id Current raw session id.
	 * @return string The id to use going forward (new when rotated, unchanged otherwise).
	 */
	public static function maybe_rotate( $id ) {
		global $wpdb;

		if ( ! self::is_installed() || ! self::looks_like_session_id( $id ) ) {
			return $id;
		}

		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, rotated_at FROM {$table} WHERE session_hash = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				self::hash( $id )
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return $id;
		}

		if ( strtotime( $row['rotated_at'] . ' UTC' ) > time() - self::ROTATE_AFTER ) {
			return $id; // Not due for rotation yet.
		}

		$new_id  = self::generate_id();
		$now     = time();
		$updated = $wpdb->update(
			$table,
			array(
				'session_hash' => self::hash( $new_id ),
				'rotated_at'   => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + self::SESSION_LIFETIME ),
			),
			array( 'id' => (int) $row['id'] ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		return $updated ? $new_id : $id;
	}

	/**
	 * Delete a session by its raw id.
	 *
	 * @param string $id Raw session id.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;
		if ( ! self::is_installed() || ! self::looks_like_session_id( $id ) ) {
			return;
		}
		$wpdb->delete( self::table_name(), array( 'session_hash' => self::hash( $id ) ), array( '%s' ) );
	}

	/**
	 * Remove expired sessions. Intended to run from cron.
	 *
	 * @return void
	 */
	public static function purge_expired() {
		global $wpdb;
		if ( ! self::is_installed() ) {
			return;
		}
		$table = self::table_name();
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE expires_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL
				gmdate( 'Y-m-d H:i:s', time() )
			)
		);
	}

	/**
	 * Generate a cryptographically-random raw session id (64 hex chars / 256 bits).
	 *
	 * @return string
	 */
	private static function generate_id() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * SHA-256 of a raw session id — the only form stored in the database.
	 *
	 * @param string $id
	 * @return string
	 */
	private static function hash( $id ) {
		return hash( 'sha256', $id );
	}

	/**
	 * 32-byte encryption key derived from the site's secret salts. A DB-only leak cannot
	 * decrypt stored tokens without wp-config.php. If the salts change, existing sessions
	 * simply become unreadable and the visitor is asked to sign in again.
	 *
	 * @return string Raw 32-byte key.
	 */
	private static function encryption_key() {
		return hash( 'sha256', wp_salt( 'secure_auth' ) . '|fmc_portal_sessions', true );
	}

	/**
	 * Encrypt a string with AES-256-GCM for storage. Returns base64( iv . tag . ciphertext ).
	 *
	 * @param string $plaintext
	 * @return string|null Null when encryption is unavailable or fails.
	 */
	private static function encrypt( $plaintext ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return null;
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', self::encryption_key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ciphertext ) {
			return null;
		}
		return base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * Decrypt a value produced by encrypt().
	 *
	 * @param string $stored
	 * @return string|null Null when decryption is unavailable or fails.
	 */
	private static function decrypt( $stored ) {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}
		$raw = base64_decode( $stored, true );
		if ( false === $raw || strlen( $raw ) < 29 ) { // 12-byte iv + 16-byte tag + >=1 byte.
			return null;
		}
		$iv         = substr( $raw, 0, 12 );
		$tag        = substr( $raw, 12, 16 );
		$ciphertext = substr( $raw, 28 );
		$plaintext  = openssl_decrypt( $ciphertext, 'aes-256-gcm', self::encryption_key(), OPENSSL_RAW_DATA, $iv, $tag );
		return ( false === $plaintext ) ? null : $plaintext;
	}
}
