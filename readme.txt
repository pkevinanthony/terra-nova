=== Terra Nova ===
Contributors: terranova
Tags: hero, video background, slider, performance, page builder
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight page and content enhancements. The companion to Terra Firma: Terra Firma makes the site run better behind the scenes, Terra Nova makes the pages themselves better.

== Description ==

= Hero =

Full-screen video or picture headers with a headline, subtitle and button, built from plain HTML and CSS (about 10 KB, no libraries).

* The picture shows immediately; the video (Vimeo, YouTube or an MP4 file) starts after the page has loaded and fades in only once it's actually playing, so there's never a black flash.
* Screen patterns (fine dots, dots, lines, grid) over the video soften compression blocks and give a filmic look. Plus an optional colour wash.
* Text and buttons are placed per screen size (desktop, notebook, tablet, phone) and shrink with the hero the same way Slider Revolution does, using CSS container units — no layout JavaScript.
* Fills the screen below the site header (it measures the header before the first paint), keeps a design shape, or uses a fixed height.
* Can use your theme's own button classes, so buttons look and hover exactly like the rest of the site.
* Respects "reduce motion" and "save data" settings. Its small script is marked so caching and optimisation plugins leave it alone.

= Import from Slider Revolution =

Terra Nova → Import slider reads how a Slider Revolution 6 slider looks on your site today — video, picture, overlay pattern, text, fonts, positions on each screen size and the fade-in timing — and creates a matching hero. Your slider isn't changed. Only the first slide is imported; picture and shape layers aren't yet.

= Using a hero =

* Shortcode: [terra_nova_hero id="123"]
* WPBakery: the "Terra Nova Hero" element.
* "Preview on the site" on the hero's edit screen shows it inside your theme's header and footer.

== Changelog ==

= 0.1.8 =
* Hero: stretches to the full window width even inside a boxed page column (like Slider Revolution's full-width sliders), without causing a horizontal scrollbar. Can be turned off per hero.

= 0.1.7 =
* Importer: text layers without their own alignment are left-aligned, as in Slider Revolution.

= 0.1.6 =
* Hero: shape layers (coloured blocks and bars behind text, with rounded corners and transparency), placed per screen size. The Slider Revolution importer brings them across, including layers hidden on some screen sizes.

= 0.1.5 =
* Hero: photo filters tint the video as well as the picture (the colour layers stay under the video), matching Slider Revolution.

= 0.1.4 =
* Hero: photo filters now match Slider Revolution exactly: its own filter values (including two-layer filters such as Nashville and Rise), applied to the picture only — a playing video stays unfiltered — with the colour layers stretched the same way.

= 0.1.3 =
* Hero: Instagram-style photo filters (X-Pro II, Clarendon, Valencia and the rest of the set Slider Revolution uses), on the picture and the video. The importer brings them across.

= 0.1.2 =
* Hero: pictures from other sites (such as Vimeo thumbnails) are copied to the Media Library with WebP sizes when you save or import, so phones get a small file from your own server.
* Hero: the picture is announced at the top of the page (preload) and has its size set, so it appears with the first paint.

= 0.1.1 =
* Hero: the video now starts 3 seconds after the page has loaded (or at the first scroll or tap), so it never slows the first paint. The picture shows straight away and stays under the video.

= 0.1.0 =
* First release: Hero (video/picture headers with screen patterns, responsive text and buttons, fade-in) and the Slider Revolution importer.
* Automatic updates from GitHub releases, with "Check for updates" on the Plugins page.
