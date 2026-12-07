<?php
/**
 * Hero: a full-screen video or image header with a few text layers, drawn
 * with plain HTML and CSS. The poster image shows at once; the video starts
 * after the page has loaded and fades in only once it's actually playing.
 *
 * Layout model (stored as JSON in post meta _tn_hero):
 * - Four screen sizes, like Slider Revolution: desktop, notebook, tablet,
 *   phone ("levels"). Each has a design grid (gw × gh); text and offsets
 *   scale down with min(1, width/gw, height/gh), done in CSS with container
 *   units so there's no layout JavaScript.
 * - Every per-size value is a list of up to four numbers; missing ones repeat
 *   the previous size.
 */

defined( 'ABSPATH' ) || exit;

class TN_Hero {

	const CPT  = 'tn_hero';
	const META = '_tn_hero';

	/** @var int Heroes drawn on this page (for unique ids). */
	private static $count = 0;
	private static $script_done = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_shortcode( 'terra_nova_hero', array( __CLASS__, 'shortcode' ) );
		add_action( 'vc_before_init', array( __CLASS__, 'wpbakery' ) );
		add_action( 'template_redirect', array( __CLASS__, 'preview' ) );
		add_action( 'wp_head', array( __CLASS__, 'preload' ), 1 );
	}

	public static function register() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Heroes', 'terra-nova' ),
					'singular_name' => __( 'Hero', 'terra-nova' ),
					'add_new_item'  => __( 'Add hero', 'terra-nova' ),
					'edit_item'     => __( 'Edit hero', 'terra-nova' ),
					'menu_name'     => __( 'Terra Nova', 'terra-nova' ),
					'all_items'     => __( 'Heroes', 'terra-nova' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-format-video',
				'menu_position'   => 58,
				'supports'        => array( 'title' ),
				'capability_type' => 'page',
				'map_meta_cap'    => true,
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Data                                                                */
	/* ------------------------------------------------------------------ */

	public static function defaults() {
		return array(
			'levels'  => array( 1240, 1024, 778 ),        // Breakpoints between desktop | notebook | tablet | phone.
			'gw'      => array( 1300, 1100, 768, 320 ),  // Design width per size.
			'gh'      => array( 700, 640, 960, 560 ),    // Design height per size.
			'height'  => array(
				'mode'     => 'fullscreen',                // fullscreen | auto | fixed.
				'offset'   => '',                          // CSS selector(s) whose height is taken off (the site header).
				'fixed'    => array( 700 ),
				'min'      => 0,
			),
			'bg'      => array(
				'color'  => '#222222',
				'poster' => '',
				'poster_id' => 0,               // Media Library copy of the picture (faster: same server, WebP sizes).
				'srcset' => '',
				'video'  => array( 'type' => '', 'id' => '', 'url' => '', 'mobile' => true ),
				'ratio'  => 1.7778,
			),
			'overlay' => array( 'color' => '', 'opacity' => 0 ),
			'filter'  => '',                   // Photo filter on the picture and video (Slider Revolution's Instagram-style filters).
			'pattern' => array( 'type' => '', 'color' => '#000000', 'opacity' => 1 ),
			'animate' => true,
			'stretch' => true,                 // Break out of the page column to the full window width.
			'layers'  => array(),
		);
	}

	public static function layer_defaults() {
		return array(
			'type'     => 'text',      // text | button | shape.
			'bg'       => '',          // Shape colour (any CSS background).
			'radius'   => '',          // Shape corner rounding.
			'opacity'  => 1,           // Shape opacity.
			'tag'      => 'div',
			'html'     => '',
			'link'     => '',
			'target'   => '',
			'class'    => '',          // Extra classes (e.g. the theme's button classes).
			'font'     => '',
			'weight'   => '',
			'style'    => '',          // normal | italic.
			'transform'=> '',
			'color'    => '#ffffff',
			'size'     => array( 16 ),
			'lh'       => array( 24 ),
			'ls'       => array( 0 ),
			'align'    => array( 'center' ),
			'w'        => array( 'auto' ),
			'h'        => array( 'auto' ),
			'x'        => array( 'c' ),  // l | c | r.
			'xo'       => array( 0 ),
			'y'        => array( 'm' ),  // t | m | b.
			'yo'       => array( 0 ),
			'scale_offsets' => true,
			'scale_text'    => true,
			'anim'     => array( 'from' => array( 50 ), 'delay' => 0, 'duration' => 700 ),
			'button'   => array(),       // Own button look when no theme class: bg, bg_hover, color, color_hover, border, border_hover, radius, padding, size, ls, lh, font, weight, transform.
			'hide'     => array(),       // Sizes (0–3) where this layer is hidden.
		);
	}

	public static function get( $id ) {
		$raw = get_post_meta( (int) $id, self::META, true );
		$d   = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return self::normalize( is_array( $d ) ? $d : array() );
	}

	public static function normalize( array $d ) {
		$def = self::defaults();
		$out = array_replace_recursive( $def, array_diff_key( $d, array( 'layers' => 1 ) ) );
		foreach ( array( 'levels', 'gw', 'gh' ) as $k ) {
			if ( isset( $d[ $k ] ) && is_array( $d[ $k ] ) ) {
				$out[ $k ] = array_values( $d[ $k ] );
			}
		}
		$out['layers'] = array();
		foreach ( (array) ( $d['layers'] ?? array() ) as $l ) {
			if ( is_array( $l ) ) {
				$merged = array_merge( self::layer_defaults(), $l );
				$merged['anim'] = array_merge( self::layer_defaults()['anim'], (array) ( $l['anim'] ?? array() ) );
				$out['layers'][] = $merged;
			}
		}
		return $out;
	}

	/** Value for size $i from a per-size list (repeats the last given value). */
	private static function lv( $list, $i ) {
		$list = array_values( (array) $list );
		if ( ! $list ) {
			return null;
		}
		return $list[ min( $i, count( $list ) - 1 ) ];
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                           */
	/* ------------------------------------------------------------------ */

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'slug' => '' ), $atts, 'terra_nova_hero' );
		$id   = (int) $atts['id'];
		if ( ! $id && $atts['slug'] ) {
			$p  = get_page_by_path( sanitize_title( $atts['slug'] ), OBJECT, self::CPT );
			$id = $p ? $p->ID : 0;
		}
		if ( ! $id || self::CPT !== get_post_type( $id ) ) {
			return current_user_can( 'edit_pages' ) ? '<p><em>' . esc_html__( 'Terra Nova: hero not found.', 'terra-nova' ) . '</em></p>' : '';
		}
		return self::render( self::get( $id ), get_the_title( $id ) );
	}

	/** A length that shrinks with the hero like Slider Revolution: min(1, W/gw, H/gh) × v. */
	private static function sc( $v, $i, $d, $scale = true ) {
		if ( ! is_numeric( $v ) ) {
			return 'auto' === $v || '' === $v || null === $v ? 'auto' : esc_attr( (string) $v );
		}
		$v = (float) $v;
		if ( 0.0 === $v ) {
			return '0px';
		}
		if ( ! $scale ) {
			return self::n( $v ) . 'px';
		}
		$gw = (float) self::lv( $d['gw'], $i );
		$gh = (float) self::lv( $d['gh'], $i );
		$a  = self::n( $v ) . 'px';
		$b  = self::n( $v * 100 / max( 1, $gw ) ) . 'cqw';
		$c  = self::n( $v * 100 / max( 1, $gh ) ) . 'cqh';
		return ( $v > 0 ? 'min(' : 'max(' ) . $a . ',' . $b . ',' . $c . ')';
	}

	private static function n( $f ) {
		return rtrim( rtrim( number_format( (float) $f, 4, '.', '' ), '0' ), '.' );
	}

	private static function color( $c ) {
		$c = trim( (string) $c );
		return preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|transparent)$/i', $c ) ? $c : '';
	}

	/**
	 * Photo filters, exactly as Slider Revolution 6 defines them (CSSgram):
	 * name => [ CSS filter, [ after: background, blend, opacity ], [ before: background, blend, opacity ] ].
	 * As in Slider Revolution, the filter itself tints both the picture and the
	 * video, while the colour layers sit on the picture only (under the video)
	 * and are stretched to 5× the hero, so mostly their centre tint shows.
	 */
	public static function filters() {
		return array(
			'1977'      => array( 'contrast(1.1) brightness(1.1) saturate(1.3)', array( 'rgba(243,106,188,.3)', 'screen', 1 ), null ),
			'aden'      => array( 'hue-rotate(-20deg) contrast(.9) saturate(.85) brightness(1.2)', array( 'linear-gradient(to right,rgba(66,10,14,.2),transparent)', 'darken', 1 ), null ),
			'brooklyn'  => array( 'contrast(.9) brightness(1.1)', array( 'radial-gradient(circle,rgba(168,223,193,.4) 70%,#c4b7c8)', 'overlay', 1 ), null ),
			'clarendon' => array( 'contrast(1.2) saturate(1.35)', null, array( 'rgba(127,187,227,.2)', 'overlay', 1 ) ),
			'earlybird' => array( 'contrast(.9) sepia(.2)', array( 'radial-gradient(circle,#d0ba8e 20%,#360309 85%,#1d0210 100%)', 'overlay', 1 ), null ),
			'gingham'   => array( 'brightness(1.05) hue-rotate(-10deg)', array( 'linear-gradient(to right,rgba(66,10,14,.2),transparent)', 'darken', 1 ), null ),
			'hudson'    => array( 'brightness(1.2) contrast(.9) saturate(1.1)', array( 'radial-gradient(circle,#a6b1ff 50%,#342134)', 'multiply', .5 ), null ),
			'inkwell'   => array( 'sepia(.3) contrast(1.1) brightness(1.1) grayscale(1)', null, null ),
			'lofi'      => array( 'saturate(1.1) contrast(1.5)', array( 'radial-gradient(circle,transparent 70%,#222 150%)', 'multiply', 1 ), null ),
			'mayfair'   => array( 'contrast(1.1) saturate(1.1)', array( 'radial-gradient(circle at 40% 40%,rgba(255,255,255,.8),rgba(255,200,200,.6),#111 60%)', 'overlay', .4 ), null ),
			'moon'      => array( 'grayscale(1) contrast(1.1) brightness(1.1)', array( '#383838', 'lighten', 1 ), array( '#a0a0a0', 'soft-light', 1 ) ),
			'nashville' => array( 'sepia(.2) contrast(1.2) brightness(1.05) saturate(1.2)', array( 'rgba(0,70,150,.4)', 'lighten', 1 ), array( 'rgba(247,176,153,.56)', 'darken', 1 ) ),
			'perpetua'  => array( '', array( 'linear-gradient(to bottom,#005b9a,#e6c13d)', 'soft-light', .5 ), null ),
			'reyes'     => array( 'sepia(.22) brightness(1.1) contrast(.85) saturate(.75)', array( '#efcdad', 'soft-light', .5 ), null ),
			'rise'      => array( 'brightness(1.05) sepia(.2) contrast(.9) saturate(.9)', array( 'radial-gradient(circle,rgba(232,197,152,.8),transparent 90%)', 'overlay', .6 ), array( 'radial-gradient(circle,rgba(236,205,169,.15) 55%,rgba(50,30,7,.4))', 'multiply', 1 ) ),
			'slumber'   => array( 'saturate(.66) brightness(1.05)', array( 'rgba(125,105,24,.5)', 'soft-light', 1 ), array( 'rgba(69,41,12,.4)', 'lighten', 1 ) ),
			'toaster'   => array( 'contrast(1.5) brightness(.9)', array( 'radial-gradient(circle,#804e0f,#3b003b)', 'screen', 1 ), null ),
			'walden'    => array( 'brightness(1.1) hue-rotate(-10deg) sepia(.3) saturate(1.6)', array( '#0044cc', 'screen', .3 ), null ),
			'willow'    => array( 'grayscale(1) contrast(.95) brightness(.9)', null, array( 'radial-gradient(circle,transparent 40%,#d4a9af 55%,#000 150%)', 'overlay', 1 ) ),
			'xpro2'     => array( 'sepia(.3)', array( 'radial-gradient(circle,#e6e7e0 40%,rgba(43,42,161,.6) 110%)', 'color-burn', 1 ), null ),
		);
	}

	/** The see-through dot or line pattern laid over the video (hides compression blocks). */
	public static function pattern_css( array $p ) {
		$color = self::color( $p['color'] ?? '' );
		$color = $color ? $color : '#000000';
		$types = array(
			'dots2'  => array( 2, '<rect width="1" height="1" fill="C"/>' ),
			'dots3'  => array( 3, '<rect width="1" height="1" fill="C"/>' ),
			'dots4'  => array( 4, '<rect width="1" height="1" fill="C"/><rect x="2" y="2" width="1" height="1" fill="C"/>' ),
			'lines2' => array( 2, '<rect width="2" height="1" fill="C"/>' ),
			'lines3' => array( 3, '<rect width="3" height="1" fill="C"/>' ),
			'grid3'  => array( 3, '<rect width="3" height="1" fill="C"/><rect width="1" height="3" fill="C"/>' ),
		);
		$t = $p['type'] ?? '';
		if ( ! isset( $types[ $t ] ) ) {
			return '';
		}
		list( $s, $shape ) = $types[ $t ];
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" shape-rendering="crispEdges">' . str_replace( 'C', $color, $shape ) . '</svg>';
		return 'background-image:url("data:image/svg+xml,' . rawurlencode( $svg ) . '");background-size:' . $s . 'px ' . $s . 'px;image-rendering:pixelated;opacity:' . self::n( max( 0, min( 1, (float) ( $p['opacity'] ?? 1 ) ) ) ) . ';';
	}

	public static function render( array $d, $label = '' ) {
		$uid  = 'tnh-' . ( ++self::$count ) . '-' . substr( md5( wp_json_encode( $d ) ), 0, 6 );
		$sel  = '#' . $uid;
		$lvls = array_values( array_map( 'intval', (array) $d['levels'] ) );
		$css  = array();

		// Root and background.
		$bg   = self::color( $d['bg']['color'] ) ? self::color( $d['bg']['color'] ) : '#222';
		$root = "position:relative;width:100%;overflow:hidden;container-type:size;background:$bg;isolation:isolate;";
		if ( ! empty( $d['stretch'] ) ) {
			// Full window width even inside a boxed column (--tn-vw is the width without the scrollbar).
			$root .= 'width:var(--tn-vw,100vw);max-width:none;margin-left:calc(50% - var(--tn-vw,100vw) / 2);margin-right:calc(50% - var(--tn-vw,100vw) / 2);';
		}
		$hm   = $d['height']['mode'];
		$css[0][ $sel ] = $root;
		for ( $i = 0; $i < 4; $i++ ) {
			$h = '';
			if ( 'fullscreen' === $hm ) {
				$h = 'height:calc(100vh - var(--tn-offset,0px));height:calc(100svh - var(--tn-offset,0px));';
				if ( (int) $d['height']['min'] ) {
					$h .= 'min-height:' . (int) $d['height']['min'] . 'px;';
				}
			} elseif ( 'fixed' === $hm ) {
				$h = 'height:' . (int) self::lv( $d['height']['fixed'], $i ) . 'px;';
			} else { // auto: keep the design grid's shape.
				$gw = (int) self::lv( $d['gw'], $i );
				$gh = (int) self::lv( $d['gh'], $i );
				$h  = 'height:min(' . $gh . 'px,' . self::n( $gh * 100 / max( 1, $gw ) ) . 'vw);';
			}
			$css[ $i ][ $sel ] = ( $css[ $i ][ $sel ] ?? '' ) . $h;
		}
		$fill = 'position:absolute;inset:0;';
		$css[0][ "$sel .tnh-poster" ] = $fill . 'width:100%;height:100%;object-fit:cover;z-index:1;';
		$css[0][ "$sel .tnh-video" ]  = 'position:absolute;left:50%;top:50%;width:max(100cqw,' . self::n( 100 * (float) $d['bg']['ratio'] ) . 'cqh);height:max(' . self::n( 100 / max( 0.1, (float) $d['bg']['ratio'] ) ) . 'cqw,100cqh);transform:translate(-50%,-50%);border:0;z-index:2;opacity:0;transition:opacity .8s ease;pointer-events:none;';
		$css[0][ "$sel .tnh-video.is-on" ] = 'opacity:1;';
		if ( self::color( $d['overlay']['color'] ) && (float) $d['overlay']['opacity'] > 0 ) {
			$css[0][ "$sel .tnh-overlay" ] = $fill . 'z-index:3;background:' . self::color( $d['overlay']['color'] ) . ';opacity:' . self::n( min( 1, (float) $d['overlay']['opacity'] ) ) . ';';
		}
		$flt = self::filters()[ ltrim( strtolower( (string) $d['filter'] ), '_' ) ] ?? null;
		if ( $flt ) {
			if ( $flt[0] ) {
				$css[0][ "$sel .tnh-poster,$sel .tnh-video" ] = 'filter:' . $flt[0] . ';';
			}
			foreach ( array( 'b' => $flt[2], 'a' => $flt[1] ) as $k => $o ) {
				if ( $o ) {
					$css[0][ "$sel .tnh-filter-$k" ] = 'position:absolute;inset:-200%;z-index:1;pointer-events:none;background:' . $o[0] . ';mix-blend-mode:' . $o[1] . ';opacity:' . self::n( $o[2] ) . ';';
				}
			}
		}
		$pat = self::pattern_css( $d['pattern'] );
		if ( $pat ) {
			$css[0][ "$sel .tnh-pattern" ] = $fill . 'z-index:4;pointer-events:none;' . $pat;
		}

		// Layers.
		$anim = ! empty( $d['animate'] );
		foreach ( $d['layers'] as $n => $l ) {
			$ls = "$sel .tnh-l$n";
			$base = 'position:absolute;z-index:' . ( 10 + $n ) . ';margin:0;box-sizing:border-box;';
			if ( $l['font'] ) {
				$base .= 'font-family:' . self::font_stack( $l['font'] ) . ';';
			}
			if ( $l['weight'] ) {
				$base .= 'font-weight:' . (int) $l['weight'] . ';';
			}
			if ( $l['style'] ) {
				$base .= 'font-style:' . esc_attr( $l['style'] ) . ';';
			}
			if ( $l['transform'] ) {
				$base .= 'text-transform:' . esc_attr( $l['transform'] ) . ';';
			}
			if ( self::color( $l['color'] ) ) {
				$base .= 'color:' . self::color( $l['color'] ) . ';';
			}
			if ( 'shape' === $l['type'] ) {
				$bgv = trim( preg_replace( '/[;{}<>]/', '', (string) $l['bg'] ) );
				$base .= ( '' !== $bgv ? 'background:' . $bgv . ';' : '' ) . ( '' !== (string) $l['radius'] ? 'border-radius:' . esc_attr( preg_replace( '/[;{}]/', '', (string) $l['radius'] ) ) . ';' : '' ) . ( (float) $l['opacity'] < 1 ? 'filter:opacity(' . self::n( max( 0, (float) $l['opacity'] ) ) . ');' : '' ) . 'pointer-events:none;';
			}
			if ( $anim ) {
				$base .= 'opacity:0;animation:tnh-in ' . (int) $l['anim']['duration'] . 'ms cubic-bezier(.37,0,.63,1) ' . (int) $l['anim']['delay'] . 'ms forwards;';
			}
			$css[0][ $ls ] = $base;

			for ( $i = 0; $i < 4; $i++ ) {
				$p  = '';
				$st = ! empty( $l['scale_text'] );
				$so = ! empty( $l['scale_offsets'] );
				if ( 'shape' !== $l['type'] && ( 'button' !== $l['type'] || '' === $l['class'] ) ) {
					$p .= 'font-size:' . self::sc( self::lv( $l['size'], $i ), $i, $d, $st ) . ';';
					$p .= 'line-height:' . self::sc( self::lv( $l['lh'], $i ), $i, $d, $st ) . ';';
					$p .= 'letter-spacing:' . self::sc( self::lv( $l['ls'], $i ), $i, $d, $st ) . ';';
				}
				$p .= 'text-align:' . esc_attr( (string) self::lv( $l['align'], $i ) ) . ';';
				$w  = self::lv( $l['w'], $i );
				$h  = self::lv( $l['h'], $i );
				$p .= 'width:' . self::sc( $w, $i, $d, true ) . ';';
				$p .= 'height:' . self::sc( $h, $i, $d, true ) . ';';
				$p .= ( 'auto' === $w || null === $w ) ? 'white-space:nowrap;' : 'white-space:normal;';

				$tx = '0';
				$ty = '0';
				$p .= 'left:auto;right:auto;top:auto;bottom:auto;';
				$xo = self::sc( self::lv( $l['xo'], $i ), $i, $d, $so );
				$yo = self::sc( self::lv( $l['yo'], $i ), $i, $d, $so );
				switch ( self::lv( $l['x'], $i ) ) {
					case 'l':
						$p .= "left:$xo;";
						break;
					case 'r':
						$p .= "right:$xo;";
						break;
					default:
						$p .= "left:calc(50% + $xo);";
						$tx = '-50%';
				}
				switch ( self::lv( $l['y'], $i ) ) {
					case 't':
						$p .= "top:$yo;";
						break;
					case 'b':
						$p .= "bottom:$yo;";
						break;
					default:
						$p .= "top:calc(50% + $yo);";
						$ty = '-50%';
				}
				$p .= "transform:translate($tx,$ty);";
				if ( $anim ) {
					$p .= '--tn-from:' . self::sc( self::lv( $l['anim']['from'], $i ), $i, $d, true ) . ';';
				}
				$p .= in_array( $i, array_map( 'intval', (array) $l['hide'] ), true ) ? 'display:none;' : 'display:block;';
				$css[ $i ][ $ls ] = ( $css[ $i ][ $ls ] ?? '' ) . $p;
			}

			// Own button look.
			if ( 'button' === $l['type'] && '' === $l['class'] ) {
				$b  = array_merge(
					array( 'bg' => '#d58f76', 'bg_hover' => '#bb725e', 'color' => '#ffffff', 'color_hover' => '#ffffff', 'border' => '', 'border_hover' => '', 'radius' => 5, 'padding' => '15px 35px 15px 39px', 'size' => 14, 'ls' => 3.64, 'lh' => 28, 'font' => '', 'weight' => 400, 'transform' => 'uppercase' ),
					(array) $l['button']
				);
				$bd = self::color( $b['border'] ) ? self::color( $b['border'] ) : self::color( $b['bg'] );
				$css[0][ "$ls .tnh-btn" ] = 'display:inline-block;text-decoration:none;cursor:pointer;transition:color .2s,background-color .2s,border-color .2s;'
					. 'background:' . self::color( $b['bg'] ) . ';color:' . self::color( $b['color'] ) . ';border:1px solid ' . $bd . ';border-radius:' . (float) $b['radius'] . 'px;padding:' . esc_attr( $b['padding'] ) . ';'
					. 'font-size:' . (float) $b['size'] . 'px;line-height:' . (float) $b['lh'] . 'px;letter-spacing:' . (float) $b['ls'] . 'px;font-weight:' . (int) $b['weight'] . ';text-transform:' . esc_attr( $b['transform'] ) . ';'
					. ( $b['font'] ? 'font-family:' . self::font_stack( $b['font'] ) . ';' : '' );
				$bh = self::color( $b['border_hover'] ) ? self::color( $b['border_hover'] ) : self::color( $b['bg_hover'] );
				$css[0][ "$ls .tnh-btn:hover,$ls .tnh-btn:focus-visible" ] = 'background:' . self::color( $b['bg_hover'] ) . ';color:' . self::color( $b['color_hover'] ) . ';border-color:' . $bh . ';';
			}
		}

		// CSS text, desktop first.
		$out = '';
		$mq  = array( '', '@media (max-width:' . (int) ( $lvls[0] ?? 1240 ) . 'px){', '@media (max-width:' . (int) ( $lvls[1] ?? 1024 ) . 'px){', '@media (max-width:' . (int) ( $lvls[2] ?? 778 ) . 'px){' );
		for ( $i = 0; $i < 4; $i++ ) {
			if ( empty( $css[ $i ] ) ) {
				continue;
			}
			$out .= $mq[ $i ];
			foreach ( $css[ $i ] as $s => $rules ) {
				$out .= $s . '{' . $rules . '}';
			}
			$out .= $i ? '}' : '';
		}
		if ( $anim && 1 === self::$count ) {
			$out .= '@keyframes tnh-in{from{opacity:0;translate:0 var(--tn-from,50px)}to{opacity:1;translate:0 0}}';
		}
		if ( $anim ) {
			$out .= "@media (prefers-reduced-motion:reduce){{$sel} [class*=tnh-l]{animation:none;opacity:1}}";
		}

		// Markup.
		$pa     = self::poster_attrs( $d );
		$poster = $pa ? esc_url( $pa['src'] ) : '';
		$video  = $d['bg']['video'];
		$h      = '<style id="' . $uid . '-css">' . $out . '</style>';
		$h     .= '<section id="' . $uid . '" class="tnh" aria-label="' . esc_attr( $label ? $label : __( 'Introduction', 'terra-nova' ) ) . '"' . ( 'fullscreen' === $hm && $d['height']['offset'] ? ' data-tn-offset="' . esc_attr( $d['height']['offset'] ) . '"' : '' ) . '>';
		if ( $poster ) {
			$h .= '<img class="tnh-poster" src="' . $poster . '"' . ( $pa['srcset'] ? ' srcset="' . esc_attr( $pa['srcset'] ) . '" sizes="100vw"' : '' ) . ( $pa['w'] ? ' width="' . (int) $pa['w'] . '" height="' . (int) $pa['h'] . '"' : '' ) . ' alt="" fetchpriority="high" decoding="async" loading="eager" data-no-lazy="1" data-skip-lazy="1" />';
		}
		foreach ( array( 'b', 'a' ) as $k ) {
			if ( isset( $css[0][ "$sel .tnh-filter-$k" ] ) ) {
				$h .= '<div class="tnh-filter-' . $k . '" aria-hidden="true"></div>';
			}
		}
		$vsrc = self::video_src( $video );
		if ( $vsrc ) {
			$h .= '<div class="tnh-video-slot" data-tn-video="' . esc_attr( $video['type'] ) . '" data-src="' . esc_url( $vsrc ) . '"' . ( empty( $video['mobile'] ) ? ' data-desktop-only="1"' : '' ) . ' hidden></div>';
		}

		if ( isset( $css[0][ "$sel .tnh-overlay" ] ) ) {
			$h .= '<div class="tnh-overlay" aria-hidden="true"></div>';
		}
		if ( $pat ) {
			$h .= '<div class="tnh-pattern" aria-hidden="true"></div>';
		}
		foreach ( $d['layers'] as $n => $l ) {
			if ( count( array_unique( array_map( 'intval', (array) $l['hide'] ) ) ) >= 4 ) {
				continue; // Hidden on every screen size.
			}
			$tag  = in_array( $l['tag'], array( 'h1', 'h2', 'h3', 'p', 'div' ), true ) ? $l['tag'] : 'div';
			$html = self::kses( $l['html'] );
			if ( 'shape' === $l['type'] ) {
				$h .= '<div class="tnh-l' . $n . '" aria-hidden="true"></div>';
			} elseif ( 'button' === $l['type'] ) {
				$cls = trim( ( $l['class'] ? $l['class'] : 'tnh-btn' ) );
				$a   = '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $l['link'] ? $l['link'] : '#' ) . '"' . ( '_blank' === $l['target'] ? ' target="_blank" rel="noopener"' : '' ) . '>' . $html . '</a>';
				$h  .= '<div class="tnh-l' . $n . '">' . $a . '</div>';
			} else {
				$inner = $l['link'] ? '<a href="' . esc_url( $l['link'] ) . '" style="color:inherit;text-decoration:none">' . $html . '</a>' : $html;
				$h    .= '<' . $tag . ' class="tnh-l' . $n . '">' . $inner . '</' . $tag . '>';
			}
		}
		$h .= '</section>';
		$h .= self::script( $uid );
		return $h;
	}

	/** The picture to show: the Media Library copy when there is one, otherwise the remote URL. */
	public static function poster_attrs( array $d ) {
		$id = (int) ( $d['bg']['poster_id'] ?? 0 );
		if ( $id && wp_attachment_is_image( $id ) ) {
			$img = wp_get_attachment_image_src( $id, 'full' );
			if ( $img ) {
				return array( 'src' => $img[0], 'srcset' => (string) wp_get_attachment_image_srcset( $id, 'full' ), 'w' => (int) $img[1], 'h' => (int) $img[2] );
			}
		}
		if ( '' === (string) $d['bg']['poster'] ) {
			return null;
		}
		return array( 'src' => $d['bg']['poster'], 'srcset' => (string) $d['bg']['srcset'], 'w' => 0, 'h' => 0 );
	}

	/**
	 * Copy a remote picture (e.g. a Vimeo thumbnail) into the Media Library,
	 * with WebP sizes, so phones get a small file from the site's own server.
	 * Returns the attachment id or 0.
	 */
	public static function localize_poster( $hero_id, array &$d ) {
		$url = (string) $d['bg']['poster'];
		if ( '' === $url || (int) $d['bg']['poster_id'] ) {
			return (int) $d['bg']['poster_id'];
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( wp_parse_url( $url, PHP_URL_HOST ) === $host ) {
			$aid = attachment_url_to_postid( $url );
			if ( $aid ) {
				$d['bg']['poster_id'] = $aid;
				$d['bg']['srcset']    = '';
			}
			return $aid;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		$info = @getimagesize( $tmp ); // phpcs:ignore
		$ext  = array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' )[ $info[2] ?? 0 ] ?? '';
		if ( ! $ext ) {
			wp_delete_file( $tmp );
			return 0;
		}
		$webp = function ( $formats ) {
			return array_merge( (array) $formats, array( 'image/jpeg' => 'image/webp', 'image/png' => 'image/webp' ) );
		};
		add_filter( 'image_editor_output_format', $webp );
		$aid = media_handle_sideload(
			array( 'name' => 'terra-nova-hero-' . (int) $hero_id . '.' . $ext, 'tmp_name' => $tmp ),
			0,
			get_the_title( $hero_id ) . ' (hero picture)'
		);
		remove_filter( 'image_editor_output_format', $webp );
		if ( is_wp_error( $aid ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		$d['bg']['poster_id'] = (int) $aid;
		$d['bg']['poster']    = (string) wp_get_attachment_url( $aid );
		$d['bg']['srcset']    = '';
		return (int) $aid;
	}

	/** Announce the first hero's picture at the top of <head>, so it downloads with the first paint. */
	public static function preload() {
		$id = 0;
		if ( ! empty( $_GET['tn_hero_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$id = (int) $_GET['tn_hero_preview']; // phpcs:ignore WordPress.Security.NonceVerification
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( $post && isset( $post->post_content ) && preg_match( '/\[terra_nova_hero[^\]]*\bid=["\']?(\d+)/', $post->post_content, $m ) ) {
				$id = (int) $m[1];
			}
		}
		if ( ! $id || self::CPT !== get_post_type( $id ) ) {
			return;
		}
		$pa = self::poster_attrs( self::get( $id ) );
		if ( ! $pa ) {
			return;
		}
		echo '<link rel="preload" as="image" href="' . esc_url( $pa['src'] ) . '"' . ( $pa['srcset'] ? ' imagesrcset="' . esc_attr( $pa['srcset'] ) . '" imagesizes="100vw"' : '' ) . ' fetchpriority="high" />' . "\n";
	}

	private static function font_stack( $f ) {
		$f = trim( preg_replace( '/[^\w\s,\'"-]/', '', (string) $f ) );
		if ( '' === $f ) {
			return 'inherit';
		}
		if ( false !== strpos( $f, ',' ) ) {
			return $f;
		}
		$serif = preg_match( '/garamond|serif|playfair|lora|merriweather|georgia|times|baskerville|bodoni|cormorant/i', $f ) && ! preg_match( '/sans/i', $f );
		return "'" . trim( $f, '\'"' ) . "'," . ( $serif ? 'Georgia,serif' : 'system-ui,-apple-system,sans-serif' );
	}

	public static function kses( $html ) {
		return wp_kses(
			(string) $html,
			array(
				'br'     => array(),
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
				'span'   => array( 'class' => true, 'style' => true ),
				'a'      => array( 'href' => true, 'class' => true, 'target' => true, 'rel' => true ),
			)
		);
	}

	public static function video_src( array $v ) {
		$id = preg_replace( '/[^\w-]/', '', (string) ( $v['id'] ?? '' ) );
		switch ( $v['type'] ?? '' ) {
			case 'vimeo':
				return $id ? 'https://player.vimeo.com/video/' . $id . '?background=1&autoplay=1&loop=1&muted=1&autopause=0&dnt=1&quality=auto' : '';
			case 'youtube':
				return $id ? 'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1&mute=1&loop=1&playlist=' . $id . '&controls=0&playsinline=1&rel=0&modestbranding=1&enablejsapi=1' : '';
			case 'file':
				return (string) ( $v['url'] ?? '' );
		}
		return '';
	}

	/**
	 * Tiny script: sets the header offset before the first paint, then starts
	 * the video after the page has loaded and fades it in once it plays.
	 * Marked so optimisation plugins (Terra Firma, LiteSpeed, WP Rocket…) leave it alone.
	 */
	private static function script( $uid ) {
		$js = '';
		if ( ! self::$script_done ) {
			self::$script_done = true;
			$js .= '<script data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" nowprocket>'
				. 'window.tnHero=window.tnHero||(function(){var d=document,w=window,list=[];'
				. 'function off(h){d.documentElement.style.setProperty("--tn-vw",d.documentElement.clientWidth+"px");var s=h.getAttribute("data-tn-offset");if(!s)return;var t=0;try{d.querySelectorAll(s).forEach(function(e){if(e.offsetParent!==null||getComputedStyle(e).position==="fixed")t+=e.offsetHeight;});}catch(x){}h.style.setProperty("--tn-offset",t+"px");}'
				. 'function on(f){f.classList.add("is-on");}'
				. 'function start(h){var s=h.querySelector("[data-tn-video]");if(!s||s.done)return;s.done=1;'
				. 'if((w.matchMedia&&w.matchMedia("(prefers-reduced-motion: reduce)").matches)||(navigator.connection&&navigator.connection.saveData))return;'
				. 'if(s.getAttribute("data-desktop-only")&&w.innerWidth<779)return;'
				. 'var t=s.getAttribute("data-tn-video"),src=s.getAttribute("data-src"),f;'
				. 'if(t==="file"){f=d.createElement("video");f.muted=true;f.loop=true;f.autoplay=true;f.playsInline=true;f.setAttribute("muted","");f.setAttribute("playsinline","");f.src=src;f.addEventListener("playing",function(){on(f);});}'
				. 'else{f=d.createElement("iframe");f.src=src;f.title="";f.setAttribute("aria-hidden","true");f.tabIndex=-1;f.allow="autoplay; fullscreen; picture-in-picture";'
				. 'w.addEventListener("message",function(e){if(e.source!==f.contentWindow)return;var m=e.data;if(typeof m==="string"){try{m=JSON.parse(m);}catch(x){return;}}if(!m)return;'
				. 'if(t==="vimeo"){if(m.event==="ready"){f.contentWindow.postMessage(JSON.stringify({method:"addEventListener",value:"play"}),"*");f.contentWindow.postMessage(JSON.stringify({method:"addEventListener",value:"playProgress"}),"*");}else if(m.event==="play"||m.event==="playProgress"){on(f);}}'
				. 'else if(t==="youtube"&&m.event==="onStateChange"&&m.info===1){on(f);}});'
				. 'if(t==="youtube"){f.addEventListener("load",function(){f.contentWindow.postMessage(JSON.stringify({event:"listening"}),"*");f.contentWindow.postMessage(JSON.stringify({event:"command",func:"addEventListener",args:["onStateChange"]}),"*");});}}'
				. 'f.className="tnh-video";s.parentNode.insertBefore(f,s.nextSibling);}'
				// The poster shows at once; the video waits until 3 s after the page has loaded (or the first
				// scroll, tap or key press after load), so its download never competes with the first paint.
				. 'var loaded=false,started=false,ev=["scroll","pointerdown","touchstart","keydown","wheel"];'
				. 'function go(){if(started||!loaded)return;started=true;ev.forEach(function(e){w.removeEventListener(e,go,{passive:true});});list.forEach(start);}'
				. 'function ready(){loaded=true;ev.forEach(function(e){w.addEventListener(e,go,{passive:true});});setTimeout(go,3000);}'
				. 'if(d.readyState==="complete")ready();else w.addEventListener("load",ready);'
				. 'var rt;w.addEventListener("resize",function(){clearTimeout(rt);rt=setTimeout(function(){list.forEach(off);},150);});'
				. 'return{add:function(id){var h=d.getElementById(id);if(!h)return;off(h);list.push(h);if(started)start(h);}};})();'
				. '</script>';
		}
		$js .= '<script data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" nowprocket>tnHero.add(' . wp_json_encode( $uid ) . ');</script>';
		return $js;
	}

	/* ------------------------------------------------------------------ */
	/* Page builders and preview                                           */
	/* ------------------------------------------------------------------ */

	public static function wpbakery() {
		if ( ! function_exists( 'vc_map' ) ) {
			return;
		}
		$opts  = array( __( '— Choose a hero —', 'terra-nova' ) => '' );
		$posts = get_posts( array( 'post_type' => self::CPT, 'numberposts' => 100, 'post_status' => 'publish' ) );
		foreach ( $posts as $p ) {
			$opts[ $p->post_title . ' (#' . $p->ID . ')' ] = (string) $p->ID;
		}
		vc_map(
			array(
				'name'        => __( 'Terra Nova Hero', 'terra-nova' ),
				'base'        => 'terra_nova_hero',
				'icon'        => 'dashicons dashicons-format-video',
				'category'    => __( 'Content', 'terra-nova' ),
				'description' => __( 'Lightweight video or image header', 'terra-nova' ),
				'params'      => array(
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Hero', 'terra-nova' ),
						'param_name'  => 'id',
						'value'       => $opts,
						'admin_label' => true,
					),
				),
			)
		);
	}

	/** ?tn_hero_preview=ID shows a hero inside the site's own header and footer (editors only). */
	public static function preview() {
		if ( empty( $_GET['tn_hero_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id = (int) $_GET['tn_hero_preview']; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! current_user_can( 'edit_post', $id ) || self::CPT !== get_post_type( $id ) ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		get_header();
		echo self::render( self::get( $id ), get_the_title( $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in render().
		echo '<div style="height:60vh"></div>';
		get_footer();
		exit;
	}
}
