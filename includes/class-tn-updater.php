<?php
/**
 * Updates from GitHub releases.
 *
 * Each release on github.com/<repo> carries a terra-nova.zip asset; the newest
 * one that isn't a draft or pre-release is offered on the Plugins page, with
 * its release notes as the changelog. (Licensing comes later.)
 */

defined( 'ABSPATH' ) || exit;

class TN_Updater {

	const CACHE = 'tn_github_release';
	const ASSET = 'terra-nova.zip';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'update_check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_post_tn_check_updates', array( __CLASS__, 'check_now' ) );
	}

	/** owner/repo on GitHub; empty switches GitHub updates off. */
	public static function repo() {
		$r = defined( 'TN_UPDATE_REPO' ) ? (string) TN_UPDATE_REPO : '';
		$r = (string) apply_filters( 'terra_nova_update_repo', $r );
		return preg_match( '#^[\w.-]+/[\w.-]+$#', $r ) ? $r : '';
	}

	public static function active() {
		return '' !== self::repo();
	}

	/**
	 * The newest release: version, zip URL, notes, date. Cached for 12 hours
	 * (GitHub allows 60 unauthenticated API calls an hour per server).
	 *
	 * @return array|null
	 */
	public static function release( $force = false ) {
		if ( ! self::active() ) {
			return null;
		}
		$c = get_transient( self::CACHE );
		if ( ! $force && is_array( $c ) ) {
			return $c['version'] ? $c : null;
		}
		$api = (string) apply_filters( 'terra_nova_update_api', 'https://api.github.com/repos/' . self::repo() . '/releases/latest' );
		$r   = wp_remote_get( $api, array( 'timeout' => 15, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28' ) ) );
		$j   = is_wp_error( $r ) ? null : json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || empty( $j['tag_name'] ) ) {
			set_transient( self::CACHE, array( 'version' => '', 'error' => is_wp_error( $r ) ? $r->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r ) ), HOUR_IN_SECONDS );
			return null;
		}
		$zip = '';
		foreach ( (array) ( $j['assets'] ?? array() ) as $a ) {
			if ( self::ASSET === ( $a['name'] ?? '' ) && ! empty( $a['browser_download_url'] ) ) {
				$zip = (string) $a['browser_download_url'];
			}
		}
		$out = array(
			'version'   => ltrim( (string) $j['tag_name'], 'vV' ),
			'package'   => $zip,
			'notes'     => (string) ( $j['body'] ?? '' ),
			'published' => (string) ( $j['published_at'] ?? '' ),
			'url'       => (string) ( $j['html_url'] ?? '' ),
		);
		set_transient( self::CACHE, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	public static function clear() {
		delete_transient( self::CACHE );
	}

	public static function update_check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) || ! self::active() ) {
			return $transient;
		}
		$rel = self::release();
		if ( ! $rel ) {
			return $transient;
		}
		$file = plugin_basename( TN_FILE );
		$item = (object) array(
			'id'           => 'github.com/' . self::repo(),
			'slug'         => dirname( $file ),
			'plugin'       => $file,
			'new_version'  => $rel['version'],
			'url'          => 'https://github.com/' . self::repo(),
			'package'      => $rel['package'],
			'requires'     => '6.2',
			'requires_php' => '7.4',
		);
		// The version on disk, as WordPress just read it. TN_VERSION can be stale:
		// during an update this request still runs the old code, and comparing with
		// it left "update to the version you have" showing until the next check.
		$installed = isset( $transient->checked[ $file ] ) ? (string) $transient->checked[ $file ] : TN_VERSION;
		if ( version_compare( $rel['version'], $installed, '>' ) && '' !== $rel['package'] ) {
			$transient->response[ $file ] = $item;
			unset( $transient->no_update[ $file ] );
		} else {
			unset( $transient->response[ $file ] );
			$transient->no_update[ $file ] = $item;
		}
		return $transient;
	}

	/** GitHub's Markdown release notes as simple, safe HTML for the "View details" box. */
	public static function notes_html( $md ) {
		$out  = '';
		$list = false;
		foreach ( preg_split( '/\r?\n/', (string) $md ) as $line ) {
			$t = trim( $line );
			if ( preg_match( '/^[*-]\s+(.*)$/', $t, $m ) ) {
				$out .= ( $list ? '' : '<ul>' ) . '<li>' . self::inline( $m[1] ) . '</li>';
				$list = true;
				continue;
			}
			if ( $list ) {
				$out .= '</ul>';
				$list = false;
			}
			if ( preg_match( '/^#{1,6}\s+(.*)$/', $t, $m ) ) {
				$out .= '<h4>' . self::inline( $m[1] ) . '</h4>';
			} elseif ( '' !== $t ) {
				$out .= '<p>' . self::inline( $t ) . '</p>';
			}
		}
		return $out . ( $list ? '</ul>' : '' );
	}

	private static function inline( $s ) {
		$s = esc_html( $s );
		$s = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s );
		return preg_replace( '/`([^`]+)`/', '<code>$1</code>', $s );
	}

	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || dirname( plugin_basename( TN_FILE ) ) !== $args->slug || ! self::active() ) {
			return $result;
		}
		$rel = self::release( true );
		if ( ! $rel ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Terra Nova',
			'slug'          => $args->slug,
			'version'       => $rel['version'],
			'author'        => 'Terra Nova',
			'homepage'      => 'https://github.com/' . self::repo(),
			'requires'      => '6.2',
			'requires_php'  => '7.4',
			'last_updated'  => $rel['published'],
			'download_link' => $rel['package'],
			'sections'      => array(
				'description' => esc_html__( 'Lightweight page and content enhancements: fast video and picture heroes, with an importer for Slider Revolution sliders.', 'terra-nova' ),
				'changelog'   => wp_kses_post( self::notes_html( $rel['notes'] ) . ( $rel['url'] ? '<p><a href="' . esc_url( $rel['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Release on GitHub', 'terra-nova' ) . '</a></p>' : '' ) ),
			),
		);
	}

	/** "Check for updates" under Terra Nova on the Plugins page. */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( TN_FILE ) === $file && self::active() && current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tn_check_updates' ), 'tn_check_updates' ) ) . '">' . esc_html__( 'Check for updates', 'terra-nova' ) . '</a>';
		}
		return $links;
	}

	public static function check_now() {
		check_admin_referer( 'tn_check_updates' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-nova' ) );
		}
		self::clear();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php?plugin_status=all' ) );
		exit;
	}
}
