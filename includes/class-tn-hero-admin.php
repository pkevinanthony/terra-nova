<?php
/**
 * Hero editing screen, preview link and the Slider Revolution importer.
 */

defined( 'ABSPATH' ) || exit;

class TN_Hero_Admin {

	public static function init() {
		add_action( 'add_meta_boxes_' . TN_Hero::CPT, array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . TN_Hero::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_tn_rs_import', array( __CLASS__, 'import' ) );
		add_filter( 'manage_' . TN_Hero::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . TN_Hero::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function columns( $c ) {
		$c['tn_code'] = __( 'Shortcode', 'terra-nova' );
		return $c;
	}

	public static function column( $col, $id ) {
		if ( 'tn_code' === $col ) {
			echo '<code style="user-select:all">[terra_nova_hero id="' . (int) $id . '"]</code>';
		}
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . TN_Hero::CPT,
			__( 'Import from Slider Revolution', 'terra-nova' ),
			__( 'Import slider', 'terra-nova' ),
			'edit_pages',
			'tn-rs-import',
			array( __CLASS__, 'import_page' )
		);
	}

	public static function import_page() {
		$sliders = TN_RS_Import::sliders();
		echo '<div class="wrap"><h1>' . esc_html__( 'Import from Slider Revolution', 'terra-nova' ) . '</h1>';
		echo '<p style="max-width:680px">' . esc_html__( 'Terra Nova reads how the slider looks on your site today — video, picture, overlay pattern, text, fonts, positions on each screen size and the fade-in timing — and makes a lightweight hero from it. Your slider isn’t changed. Only the first slide is imported; picture and shape layers aren’t yet.', 'terra-nova' ) . '</p>';
		if ( ! shortcode_exists( 'rev_slider' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Slider Revolution isn’t active. Activate it to import, then you can deactivate it again.', 'terra-nova' ) . '</p></div></div>';
			return;
		}
		if ( ! $sliders ) {
			echo '<p>' . esc_html__( 'No sliders found.', 'terra-nova' ) . '</p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tn_rs_import' );
		echo '<input type="hidden" name="action" value="tn_rs_import" /><select name="alias">';
		foreach ( $sliders as $alias => $title ) {
			echo '<option value="' . esc_attr( $alias ) . '">' . esc_html( $title . ' (' . $alias . ')' ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Import', 'terra-nova' ), 'primary', 'submit', false );
		echo '</form></div>';
	}

	public static function import() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-nova' ) );
		}
		check_admin_referer( 'tn_rs_import' );
		$alias = isset( $_POST['alias'] ) ? sanitize_title( wp_unslash( $_POST['alias'] ) ) : '';
		$model = TN_RS_Import::from_alias( $alias );
		if ( is_wp_error( $model ) ) {
			wp_die( esc_html( $model->get_error_message() ), '', array( 'back_link' => true ) );
		}
		$sliders = TN_RS_Import::sliders();
		$id      = wp_insert_post(
			array(
				'post_type'   => TN_Hero::CPT,
				'post_status' => 'publish',
				'post_title'  => $sliders[ $alias ] ?? $alias,
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			wp_die( esc_html__( 'Couldn’t save the hero.', 'terra-nova' ) );
		}
		TN_Hero::localize_poster( $id, $model );
		update_post_meta( $id, TN_Hero::META, wp_slash( wp_json_encode( $model ) ) );
		update_post_meta( $id, '_tn_source', 'revslider:' . $alias );
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit&tn_imported=1' ) );
		exit;
	}

	public static function notices() {
		if ( ! empty( $_GET['tn_imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Imported. Use “Preview on the site” to compare it with the slider, then put the shortcode where the slider was.', 'terra-nova' ) . '</p></div>';
		}
		if ( ! empty( $_GET['tn_json_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The advanced layout wasn’t valid JSON, so it wasn’t changed. Other settings were saved.', 'terra-nova' ) . '</p></div>';
		}
	}

	public static function boxes() {
		add_meta_box( 'tn_hero', __( 'Hero', 'terra-nova' ), array( __CLASS__, 'box' ), TN_Hero::CPT, 'normal', 'high' );
	}

	public static function box( $post ) {
		$d = TN_Hero::get( $post->ID );
		wp_nonce_field( 'tn_hero_save', 'tn_hero_nonce' );
		$f  = 'tn';
		$in = function ( $name, $val, $attrs = '' ) use ( $f ) {
			return '<input type="text" name="' . $f . '[' . esc_attr( $name ) . ']" value="' . esc_attr( (string) $val ) . '" ' . $attrs . ' />';
		};
		$sel = function ( $name, $val, $opts ) use ( $f ) {
			$h = '<select name="' . $f . '[' . esc_attr( $name ) . ']">';
			foreach ( $opts as $k => $label ) {
				$h .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $h . '</select>';
		};
		$row = function ( $label, $html, $help = '' ) {
			return '<tr><th scope="row" style="width:190px">' . esc_html( $label ) . '</th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>';
		};

		if ( 'publish' === $post->post_status ) {
			echo '<p><code style="user-select:all;font-size:13px">[terra_nova_hero id="' . (int) $post->ID . '"]</code> &nbsp; ';
			echo '<a class="button" target="_blank" href="' . esc_url( add_query_arg( 'tn_hero_preview', $post->ID, home_url( '/' ) ) ) . '">' . esc_html__( 'Preview on the site', 'terra-nova' ) . '</a></p>';
		}
		$v = $d['bg']['video'];
		echo '<h3>' . esc_html__( 'Background', 'terra-nova' ) . '</h3><table class="form-table" role="presentation">';
		echo $row( __( 'Video', 'terra-nova' ), $sel( 'video_type', $v['type'], array( '' => __( 'None', 'terra-nova' ), 'vimeo' => 'Vimeo', 'youtube' => 'YouTube', 'file' => __( 'Video file (MP4)', 'terra-nova' ) ) ) . ' ' . $in( 'video_id', $v['type'] === 'file' ? $v['url'] : $v['id'], 'class="regular-text" placeholder="' . esc_attr__( 'Video ID or file URL', 'terra-nova' ) . '"' ), __( 'Plays muted on a loop, starts after the page has loaded and fades in once it’s playing.', 'terra-nova' ) ); // phpcs:ignore
		echo $row( __( 'Play video on phones', 'terra-nova' ), '<label><input type="checkbox" name="tn[video_mobile]" value="1"' . checked( ! empty( $v['mobile'] ), true, false ) . ' /> ' . esc_html__( 'Yes (phones on cellular data that ask to save data never get the video)', 'terra-nova' ) . '</label>' ); // phpcs:ignore
		echo $row( __( 'Picture', 'terra-nova' ), $in( 'poster', $d['bg']['poster'], 'class="large-text"' ), __( 'Shows straight away and while the video loads. Use a still from the video. Pictures from other sites are copied to your Media Library with small WebP sizes for phones when you save.', 'terra-nova' ) ); // phpcs:ignore
		echo $row( __( 'Background colour', 'terra-nova' ), $in( 'bg_color', $d['bg']['color'], 'class="small-text" style="width:100px"' ) ); // phpcs:ignore
		echo $row(
			__( 'Screen pattern', 'terra-nova' ),
			$sel( 'pattern', $d['pattern']['type'], array( '' => __( 'None', 'terra-nova' ), 'dots2' => __( 'Fine dots (2×2)', 'terra-nova' ), 'dots3' => __( 'Dots (3×3)', 'terra-nova' ), 'dots4' => __( 'Diagonal dots (4×4)', 'terra-nova' ), 'lines2' => __( 'Fine lines', 'terra-nova' ), 'lines3' => __( 'Lines', 'terra-nova' ), 'grid3' => __( 'Grid', 'terra-nova' ) ) )
				. ' ' . $in( 'pattern_color', $d['pattern']['color'], 'style="width:100px"' ) . ' ' . esc_html__( 'opacity', 'terra-nova' ) . ' ' . $in( 'pattern_opacity', $d['pattern']['opacity'], 'style="width:60px"' ),
			__( 'A fine see-through pattern over the video softens compression blocks and gives a filmic look.', 'terra-nova' )
		); // phpcs:ignore
		$fo = array( '' => __( 'None', 'terra-nova' ) );
		foreach ( array_keys( TN_Hero::filters() ) as $fk ) {
			$fo[ $fk ] = ucfirst( $fk );
		}
		echo $row( __( 'Photo filter', 'terra-nova' ), $sel( 'filter', $d['filter'], $fo ), __( 'Instagram-style colour treatment for the picture and video (the same filters Slider Revolution offers).', 'terra-nova' ) ); // phpcs:ignore
		echo $row( __( 'Colour wash', 'terra-nova' ), $in( 'overlay_color', $d['overlay']['color'], 'style="width:100px" placeholder="#000000"' ) . ' ' . esc_html__( 'opacity', 'terra-nova' ) . ' ' . $in( 'overlay_opacity', $d['overlay']['opacity'], 'style="width:60px"' ), __( 'A tint over the video to make text easier to read. 0 = none.', 'terra-nova' ) ); // phpcs:ignore
		echo '</table><h3>' . esc_html__( 'Size', 'terra-nova' ) . '</h3><table class="form-table" role="presentation">';
		echo $row( __( 'Height', 'terra-nova' ), $sel( 'height_mode', $d['height']['mode'], array( 'fullscreen' => __( 'Fill the screen below the header', 'terra-nova' ), 'auto' => __( 'Keep the design’s shape', 'terra-nova' ), 'fixed' => __( 'Fixed height', 'terra-nova' ) ) ) ); // phpcs:ignore
		echo $row( __( 'Header to leave room for', 'terra-nova' ), $in( 'offset', $d['height']['offset'], 'class="large-text code"' ), __( 'CSS selector of the site header (fill-the-screen only).', 'terra-nova' ) ); // phpcs:ignore
		echo $row( __( 'Full width', 'terra-nova' ), '<label><input type="checkbox" name="tn[stretch]" value="1"' . checked( ! empty( $d['stretch'] ), true, false ) . ' /> ' . esc_html__( 'Stretch to the full window width, even inside a boxed page column', 'terra-nova' ) . '</label>' ); // phpcs:ignore
		echo $row( __( 'Fade text in', 'terra-nova' ), '<label><input type="checkbox" name="tn[animate]" value="1"' . checked( ! empty( $d['animate'] ), true, false ) . ' /> ' . esc_html__( 'Slide each line up into place when the page opens', 'terra-nova' ) . '</label>' ); // phpcs:ignore
		echo '</table>';

		echo '<h3>' . esc_html__( 'Text and buttons', 'terra-nova' ) . '</h3>';
		foreach ( $d['layers'] as $n => $l ) {
			echo '<div style="border:1px solid #dcdcde;border-radius:6px;padding:8px 12px;margin:0 0 10px;background:#fff"><table class="form-table" role="presentation" style="margin:0">';
			echo $row( 'button' === $l['type'] ? __( 'Button text', 'terra-nova' ) : __( 'Text', 'terra-nova' ), '<textarea name="tn[layers][' . $n . '][html]" rows="2" class="large-text">' . esc_textarea( $l['html'] ) . '</textarea>' ); // phpcs:ignore
			echo $row( __( 'Link', 'terra-nova' ), '<input type="text" name="tn[layers][' . $n . '][link]" value="' . esc_attr( $l['link'] ) . '" class="large-text" />' ); // phpcs:ignore
			if ( 'button' !== $l['type'] ) {
				$tags = array( 'div' => 'div', 'p' => 'p', 'h1' => 'h1', 'h2' => 'h2', 'h3' => 'h3' );
				$h    = '<select name="tn[layers][' . $n . '][tag]">';
				foreach ( $tags as $k => $t ) {
					$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $l['tag'], $k, false ) . '>' . esc_html( $t ) . '</option>';
				}
				echo $row( __( 'Heading level', 'terra-nova' ), $h . '</select>', __( 'Use h1 for the page’s main title if the page doesn’t already have one.', 'terra-nova' ) ); // phpcs:ignore
			}
			echo $row( __( 'Font, weight, colour', 'terra-nova' ), '<input type="text" name="tn[layers][' . $n . '][font]" value="' . esc_attr( $l['font'] ) . '" style="width:200px" /> <input type="text" name="tn[layers][' . $n . '][weight]" value="' . esc_attr( (string) $l['weight'] ) . '" style="width:60px" /> <input type="text" name="tn[layers][' . $n . '][color]" value="' . esc_attr( $l['color'] ) . '" style="width:100px" />' ); // phpcs:ignore
			echo '</table></div>';
		}
		echo '<details style="margin-top:12px"><summary><strong>' . esc_html__( 'Advanced: full layout (JSON)', 'terra-nova' ) . '</strong></summary>';
		echo '<p class="description">' . esc_html__( 'Every setting, including positions and sizes for desktop, notebook, tablet and phone. Lists hold one value per screen size. Fields above win over this.', 'terra-nova' ) . '</p>';
		$json = wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		echo '<textarea name="tn_json" rows="22" class="large-text code" spellcheck="false">' . esc_textarea( $json ) . '</textarea>';
		echo '<input type="hidden" name="tn_json_hash" value="' . esc_attr( md5( $json ) ) . '" /></details>';
	}

	public static function save( $id, $post ) {
		if ( ! isset( $_POST['tn_hero_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tn_hero_nonce'] ) ), 'tn_hero_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$d = TN_Hero::get( $id );

		// Advanced JSON first (only if it was edited).
		$json = isset( $_POST['tn_json'] ) ? wp_unslash( $_POST['tn_json'] ) : ''; // phpcs:ignore -- decoded and normalised below.
		$hash = isset( $_POST['tn_json_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['tn_json_hash'] ) ) : '';
		$bad  = false;
		if ( '' !== $json && md5( $json ) !== $hash ) {
			$j = json_decode( $json, true );
			if ( is_array( $j ) ) {
				$d = TN_Hero::normalize( $j );
			} else {
				$bad = true;
			}
		}

		$p   = isset( $_POST['tn'] ) && is_array( $_POST['tn'] ) ? wp_unslash( $_POST['tn'] ) : array(); // phpcs:ignore -- each value sanitised below.
		$txt = function ( $k ) use ( $p ) {
			return isset( $p[ $k ] ) ? sanitize_text_field( $p[ $k ] ) : null;
		};
		$vt = $txt( 'video_type' );
		if ( null !== $vt ) {
			$vid = (string) $txt( 'video_id' );
			$d['bg']['video'] = array(
				'type'   => in_array( $vt, array( 'vimeo', 'youtube', 'file' ), true ) ? $vt : '',
				'id'     => 'file' === $vt ? '' : preg_replace( '/[^\w-]/', '', $vid ),
				'url'    => 'file' === $vt ? esc_url_raw( $vid ) : '',
				'mobile' => ! empty( $p['video_mobile'] ),
			);
			$poster = esc_url_raw( (string) $txt( 'poster' ) );
			if ( $poster !== $d['bg']['poster'] ) {
				$d['bg']['poster']    = $poster;
				$d['bg']['srcset']    = '';
				$d['bg']['poster_id'] = 0;
			}
			$d['bg']['color']        = (string) $txt( 'bg_color' );
			$d['pattern']['type']    = (string) $txt( 'pattern' );
			$d['pattern']['color']   = (string) $txt( 'pattern_color' );
			$d['pattern']['opacity'] = (float) $txt( 'pattern_opacity' );
			$d['overlay']['color']   = (string) $txt( 'overlay_color' );
			$d['overlay']['opacity'] = (float) $txt( 'overlay_opacity' );
			$d['height']['mode']     = in_array( $txt( 'height_mode' ), array( 'fullscreen', 'auto', 'fixed' ), true ) ? $txt( 'height_mode' ) : 'fullscreen';
			$d['height']['offset']   = (string) $txt( 'offset' );
			$d['animate']            = ! empty( $p['animate'] );
			$d['stretch']            = ! empty( $p['stretch'] );
			$d['filter']             = isset( TN_Hero::filters()[ (string) $txt( 'filter' ) ] ) ? (string) $txt( 'filter' ) : '';
		}
		foreach ( (array) ( $p['layers'] ?? array() ) as $n => $lp ) {
			if ( ! isset( $d['layers'][ $n ] ) || ! is_array( $lp ) ) {
				continue;
			}
			$d['layers'][ $n ]['html']   = TN_Hero::kses( $lp['html'] ?? '' );
			$d['layers'][ $n ]['link']   = esc_url_raw( $lp['link'] ?? '' );
			$d['layers'][ $n ]['font']   = sanitize_text_field( $lp['font'] ?? '' );
			$d['layers'][ $n ]['weight'] = preg_replace( '/\D/', '', (string) ( $lp['weight'] ?? '' ) );
			$d['layers'][ $n ]['color']  = sanitize_text_field( $lp['color'] ?? '' );
			if ( isset( $lp['tag'] ) ) {
				$d['layers'][ $n ]['tag'] = in_array( $lp['tag'], array( 'div', 'p', 'h1', 'h2', 'h3' ), true ) ? $lp['tag'] : 'div';
			}
		}
		$d = TN_Hero::normalize( $d );
		TN_Hero::localize_poster( $id, $d ); // Pictures from other sites are copied here (with WebP sizes).
		update_post_meta( $id, TN_Hero::META, wp_slash( wp_json_encode( $d ) ) );
		if ( $bad ) {
			add_filter(
				'redirect_post_location',
				function ( $loc ) {
					return add_query_arg( 'tn_json_error', 1, $loc );
				}
			);
		}
	}
}
