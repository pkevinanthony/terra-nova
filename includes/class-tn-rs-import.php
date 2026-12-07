<?php
/**
 * Import a Slider Revolution 6 slider as a Terra Nova hero.
 *
 * Instead of decoding Slider Revolution's database format, this asks Slider
 * Revolution to draw the slider (its shortcode) and reads the result: the
 * same positions, sizes, fonts, timings, video and overlay pattern the site
 * shows today. Only the first slide is imported.
 */

defined( 'ABSPATH' ) || exit;

class TN_RS_Import {

	/** Sliders available to import: alias => title. */
	public static function sliders() {
		global $wpdb;
		$t = $wpdb->prefix . 'revslider_sliders';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) { // phpcs:ignore
			return array();
		}
		$rows = $wpdb->get_results( "SELECT alias, title FROM {$t} WHERE type != 'template' OR type IS NULL ORDER BY title" ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->alias ] = $r->title;
		}
		return $out;
	}

	/** @return array|WP_Error A hero model. */
	public static function from_alias( $alias ) {
		if ( ! shortcode_exists( 'rev_slider' ) ) {
			return new WP_Error( 'tn_rs_missing', __( 'Slider Revolution isn’t active, so its sliders can’t be read.', 'terra-nova' ) );
		}
		$html = do_shortcode( '[rev_slider alias="' . esc_attr( sanitize_title( $alias ) ) . '"]' );
		return self::from_html( $html );
	}

	/** @return array|WP_Error */
	public static function from_html( $html ) {
		if ( false === stripos( (string) $html, '<rs-module' ) ) {
			return new WP_Error( 'tn_rs_markup', __( 'Couldn’t find a Slider Revolution 6 slider in that output.', 'terra-nova' ) );
		}
		$d   = TN_Hero::defaults();
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="tn-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		$xp = new DOMXPath( $doc );

		// Size and layout from setREVStartSize({...}).
		if ( preg_match( '/setREVStartSize\(\{(.*?)\}\)/s', $html, $m ) ) {
			$args = $m[1];
			foreach ( array( 'rl' => 'levels', 'gw' => 'gw', 'gh' => 'gh' ) as $k => $to ) {
				if ( preg_match( '/\b' . $k . ':\[([\d,\s.]+)\]/', $args, $mm ) ) {
					$vals = array_map( 'intval', array_map( 'trim', explode( ',', $mm[1] ) ) );
					$d[ $to ] = 'levels' === $to ? array_slice( $vals, 0, 3 ) : $vals;
				}
			}
			$layout = preg_match( "/layout:'(\w+)'/", $args, $mm ) ? $mm[1] : 'auto';
			$d['height']['mode'] = 'fullscreen' === $layout ? 'fullscreen' : 'auto';
			if ( preg_match( "/offsetContainer:'([^']*)'/", $args, $mm ) ) {
				// Slider Revolution switches selectors on .touchevents; ours simply takes whichever header is showing.
				$sels = array();
				foreach ( explode( ',', html_entity_decode( $mm[1] ) ) as $s ) {
					$s = trim( preg_replace( '/^html(\.[\w-]+|:not\([^)]*\))*\s+/', '', trim( $s ) ) );
					if ( '' !== $s ) {
						$sels[] = $s;
					}
				}
				$d['height']['offset'] = implode( ', ', array_unique( $sels ) );
			}
		}

		$wrap = $xp->query( '//rs-module-wrap' )->item( 0 );
		if ( $wrap && preg_match( '/background(?:-color)?:\s*(#[0-9a-f]{3,8}|rgba?\([^)]*\))/i', (string) $wrap->getAttribute( 'style' ), $mm ) ) {
			$d['bg']['color'] = $mm[1];
		}

		$slide = $xp->query( '//rs-slide' )->item( 0 );
		if ( ! $slide ) {
			return new WP_Error( 'tn_rs_slide', __( 'The slider has no slides.', 'terra-nova' ) );
		}

		// Photo filter (Instagram-style) on the slide's picture and video.
		$mf = strtolower( ltrim( (string) $slide->getAttribute( 'data-mediafilter' ), '_' ) );
		if ( $mf && isset( TN_Hero::filters()[ $mf ] ) ) {
			$d['filter'] = $mf;
		}

		// Background image (or the video's thumbnail).
		$img = $xp->query( './/img[contains(@class,"rev-slidebg")]', $slide )->item( 0 );
		if ( $img ) {
			$src = $img->getAttribute( 'data-lazyload' );
			if ( ! $src || false !== strpos( $src, 'dummy.png' ) ) {
				$src = $img->getAttribute( 'src' );
			}
			if ( $src && false === strpos( $src, 'dummy.png' ) ) {
				$src = self::abs_url( $src );
				$d['bg']['poster'] = $src;
				// Vimeo thumbnails come in any size: ask for sharp ones.
				if ( preg_match( '#^(https://i\.vimeocdn\.com/video/[\w-]+?-d)_\d+(x\d+)?$#', $src, $vm ) ) {
					$d['bg']['poster'] = $vm[1] . '_1920x1080';
					$d['bg']['srcset'] = $vm[1] . '_640x360 640w, ' . $vm[1] . '_1280x720 1280w, ' . $vm[1] . '_1920x1080 1920w';
				}
			}
		}

		// Background video and its dotted overlay.
		$v = $xp->query( './/rs-bgvideo', $slide )->item( 0 );
		if ( $v ) {
			if ( $v->getAttribute( 'data-vimeoid' ) ) {
				$d['bg']['video'] = array( 'type' => 'vimeo', 'id' => $v->getAttribute( 'data-vimeoid' ), 'url' => '', 'mobile' => true );
			} elseif ( $v->getAttribute( 'data-ytid' ) ) {
				$d['bg']['video'] = array( 'type' => 'youtube', 'id' => $v->getAttribute( 'data-ytid' ), 'url' => '', 'mobile' => true );
			} elseif ( $v->getAttribute( 'data-mp4' ) ) {
				$d['bg']['video'] = array( 'type' => 'file', 'id' => '', 'url' => self::abs_url( $v->getAttribute( 'data-mp4' ) ), 'mobile' => true );
			}
			$vo = self::kv( $v->getAttribute( 'data-video' ) );
			if ( isset( $vo['nse'] ) && 'true' === $vo['nse'][0] ) {
				$d['bg']['video']['mobile'] = false;
			}
			$do = isset( $vo['do'] ) ? (int) $vo['do'][0] : 0;
			if ( $do ) {
				$map = array( 1 => array( 'dots2', '#000000' ), 2 => array( 'dots3', '#000000' ), 3 => array( 'dots2', '#ffffff' ), 4 => array( 'dots3', '#ffffff' ) );
				if ( isset( $map[ $do ] ) ) {
					$d['pattern'] = array( 'type' => $map[ $do ][0], 'color' => isset( $vo['docb'] ) ? $vo['docb'][0] : $map[ $do ][1], 'opacity' => 1 );
				}
			}
		}

		// Layers, in stacking order.
		$layers = array();
		foreach ( $xp->query( './/rs-layer', $slide ) as $el ) {
			$l    = self::layer( $el, $doc, $xp );
			if ( $l ) {
				$z            = preg_match( '/z-index:\s*(\d+)/', (string) $el->getAttribute( 'style' ), $zm ) ? (int) $zm[1] : 0;
				$layers[]     = array( $z, $l );
			}
		}
		usort(
			$layers,
			function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		$d['layers'] = array_map(
			function ( $x ) {
				return $x[1];
			},
			$layers
		);
		return TN_Hero::normalize( $d );
	}

	private static function layer( DOMElement $el, DOMDocument $doc, DOMXPath $xp ) {
		$type = $el->getAttribute( 'data-type' );
		if ( ! in_array( $type, array( 'text', 'button', 'shape' ), true ) ) {
			return null; // Image layers aren't imported yet.
		}
		$l     = TN_Hero::layer_defaults();
		$xy    = self::kv( $el->getAttribute( 'data-xy' ) );
		$text  = self::kv( $el->getAttribute( 'data-text' ) );
		$dim   = self::kv( $el->getAttribute( 'data-dim' ) );
		$f0    = self::kv( $el->getAttribute( 'data-frame_0' ) );
		$f1    = self::kv( $el->getAttribute( 'data-frame_1' ) );
		$style = (string) $el->getAttribute( 'style' );

		$l['x']  = isset( $xy['x'] ) ? $xy['x'] : array( 'l' );
		$l['xo'] = isset( $xy['xo'] ) ? self::nums( $xy['xo'] ) : array( 0 );
		$l['y']  = isset( $xy['y'] ) ? $xy['y'] : array( 't' );
		$l['yo'] = isset( $xy['yo'] ) ? self::nums( $xy['yo'] ) : array( 0 );
		$l['scale_offsets'] = 'off' !== $el->getAttribute( 'data-rsp_o' );
		if ( isset( $text['s'] ) ) {
			$l['size'] = self::nums( $text['s'] );
		}
		if ( isset( $text['l'] ) ) {
			$l['lh'] = self::nums( $text['l'] );
		}
		if ( isset( $text['ls'] ) ) {
			$l['ls'] = self::nums( $text['ls'] );
		}
		// Slider Revolution aligns text left unless the layer says otherwise.
		$l['align'] = isset( $text['a'] ) ? $text['a'] : array( 'left' );
		if ( isset( $text['fw'] ) ) {
			$l['weight'] = (int) $text['fw'][0];
		}
		$l['w'] = isset( $dim['w'] ) ? self::nums( $dim['w'], true ) : array( 'auto' );
		$l['h'] = isset( $dim['h'] ) ? self::nums( $dim['h'], true ) : array( 'auto' );

		if ( preg_match( '/font-family:\s*([^;]+)/i', $style, $m ) ) {
			$l['font'] = trim( $m[1], " '\"" );
		}
		if ( preg_match( '/text-transform:\s*([\w-]+)/i', $style, $m ) ) {
			$l['transform'] = $m[1];
		}
		if ( preg_match( '/font-weight:\s*(\d+)/i', $style, $m ) ) {
			$l['weight'] = (int) $m[1];
		}
		if ( preg_match( '/font-style:\s*(\w+)/i', $style, $m ) ) {
			$l['style'] = $m[1];
		}
		if ( preg_match( '/(?:^|;)\s*color:\s*(#[0-9a-f]{3,8}|rgba?\([^)]*\))/i', $style, $m ) ) {
			$l['color'] = $m[1];
		}
		$col = self::kv( $el->getAttribute( 'data-color' ) );
		if ( $col && isset( $col['c'] ) ) {
			$l['color'] = $col['c'][0];
		} elseif ( $el->getAttribute( 'data-color' ) && ! strpos( $el->getAttribute( 'data-color' ), ':' ) ) {
			$l['color'] = explode( '||', $el->getAttribute( 'data-color' ) )[0];
		}

		$vis = $el->getAttribute( 'data-vbility' );
		if ( $vis ) {
			foreach ( explode( ',', $vis ) as $i => $flag ) {
				if ( 'f' === trim( $flag ) ) {
					$l['hide'][] = $i;
				}
			}
		}

		$l['anim'] = array(
			'from'     => isset( $f0['y'] ) ? self::nums( $f0['y'] ) : array( 0 ),
			'delay'    => isset( $f1['st'] ) ? (int) $f1['st'][0] : 0,
			'duration' => isset( $f1['sp'] ) ? (int) $f1['sp'][0] : 300,
		);

		if ( 'shape' === $type ) {
			$l['type'] = 'shape';
			if ( preg_match( '/background(?:-color)?:\s*([^;]+)/i', $style, $m ) ) {
				$l['bg'] = trim( $m[1] );
			}
			if ( preg_match( '/border-radius:\s*([^;]+)/i', $style, $m ) ) {
				$l['radius'] = trim( $m[1] );
			}
			if ( preg_match( '/(?:^|;)\s*opacity:\s*([\d.]+)/i', $style, $m ) ) {
				$l['opacity'] = (float) $m[1];
			}
			$bgc = $el->getAttribute( 'data-bgcol' );
			if ( $bgc && empty( $l['bg'] ) ) {
				$l['bg'] = $bgc;
			}
			$l['html'] = '';
			return $l;
		}

		// A link inside a text layer becomes a button that keeps the theme's own button classes.
		$a = $xp->query( './/a', $el )->item( 0 );
		if ( $a && preg_match( '/button|btn/i', (string) $a->getAttribute( 'class' ) ) ) {
			$l['type']   = 'button';
			$l['class']  = trim( preg_replace( '/\s+/', ' ', (string) $a->getAttribute( 'class' ) ) );
			$l['link']   = self::abs_url( $a->getAttribute( 'href' ), true );
			$l['target'] = $a->getAttribute( 'target' ) === '_blank' ? '_blank' : '';
			$l['html']   = self::inner( $a, $doc );
		} else {
			if ( 'button' === $type ) {
				$l['type'] = 'button';
			}
			$l['html'] = self::inner( $el, $doc );
		}
		return $l;
	}

	/** "x:c;xo:18px,0,19px;" → ['x'=>['c'], 'xo'=>['18px','0','19px']]. */
	public static function kv( $s ) {
		$out = array();
		foreach ( explode( ';', (string) $s ) as $part ) {
			$part = trim( $part );
			if ( '' === $part || false === strpos( $part, ':' ) ) {
				continue;
			}
			list( $k, $v ) = array_map( 'trim', explode( ':', $part, 2 ) );
			$out[ $k ] = array_map( 'trim', explode( ',', $v ) );
		}
		return $out;
	}

	private static function nums( array $list, $allow_auto = false ) {
		return array_map(
			function ( $v ) use ( $allow_auto ) {
				$v = trim( (string) $v );
				if ( $allow_auto && ( 'auto' === $v || '' === $v ) ) {
					return 'auto';
				}
				if ( $allow_auto && preg_match( '/^-?[\d.]+%$/', $v ) ) {
					return $v; // Percentages stay percentages.
				}
				return (float) preg_replace( '/[^\d.\-]/', '', $v );
			},
			$list
		);
	}

	private static function inner( DOMNode $n, DOMDocument $doc ) {
		$h = '';
		foreach ( $n->childNodes as $c ) {
			$h .= $doc->saveHTML( $c );
		}
		return trim( preg_replace( '/\s+/', ' ', TN_Hero::kses( $h ) ) );
	}

	private static function abs_url( $u, $site_relative = false ) {
		$u = html_entity_decode( trim( (string) $u ) );
		if ( 0 === strpos( $u, '//' ) ) {
			return 'https:' . $u;
		}
		if ( $site_relative && 0 === strpos( $u, '/' ) ) {
			return home_url( $u );
		}
		return $u;
	}
}
