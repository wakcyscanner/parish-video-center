=== Parish Video Center ===
Contributors: stpacc
Tags: vimeo, video, sermons, homilies, church
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.13.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Syncs a Vimeo showcase into WordPress video posts with a gallery archive, single video pages, and VideoObject structured data.

== Description ==

Parish Video Center keeps a WordPress site in sync with a Vimeo showcase — perfect for weekly homilies, sermons, or messages. Videos become regular WordPress posts (a custom post type), so they get real permalinks, show up in search, and emit schema.org VideoObject structured data for Google video results.

* Automatic sync on a WP-Cron schedule (hourly, twice daily, daily, or weekly), plus a manual Sync Now button.
* Configurable naming: call your videos Homilies, Sermons, Messages — labels and the archive URL slug are settings.
* Video-hub landing page: split hero with the latest video's player beside a "Latest" badge, excerpt, and an Up Next list, then a "Browse all" thumbnail grid with duration badges and pagination.
* "More videos" recirculation grid at the bottom of every single video page, with thumbnail previews of other recent videos.
* Put recent videos on any page: the "Parish Videos" block (with live preview) or the [parish_videos] shortcode, as a thumbnail grid or a swipeable slider.
* Standalone embed at /video-embed/ for places the plugin can't reach — locked templates, edge workers, other sites — iframe it or fetch and inline it.
* Click-to-play player facade: pages load a poster image, and the Vimeo iframe is only injected on click (fast pages, no third-party requests until the visitor opts in; dnt=1 is set on the player).
* Videos removed from the showcase are unpublished (drafted), never deleted. Videos that return are re-published.
* Per-video "Don't overwrite with Vimeo data" lock so editors can customize a title, description, or thumbnail without sync reverting it.
* Thumbnails are sideloaded into the media library and refreshed when they change on Vimeo.
* VideoObject JSON-LD on single pages and ItemList JSON-LD on the archive.
* Google video sitemap at /video-sitemap.xml (advertised in robots.txt) and Open Graph / Twitter player tags so shared links unfurl as playable video cards.
* Updates itself from GitHub releases through the normal WordPress updates screen.
* Deep links: /your-slug/?v=<vimeo-id> redirects (301) to the matching video page.

== Installation ==

1. Upload the plugin and activate it.
2. Create a personal access token at developer.vimeo.com/apps with the "public" and "private" scopes, using the Vimeo account that owns the showcase.
3. Find your showcase ID: it is the number in the showcase URL, e.g. vimeo.com/showcase/1234567 → 1234567.
4. Go to the video post type menu → Settings, enter the token and showcase ID, and click "Test Connection".
5. Pick your labels (e.g. Homily / Homilies) and archive URL slug (e.g. homilies), then Save.
6. Click "Sync Now". Your videos appear at yoursite.org/<your-slug>/.

Security note: instead of storing the token in the database, you can define it in wp-config.php — `define( 'VIMEO_TOKEN', '...' );` — which overrides the settings field.

== Frequently Asked Questions ==

= Does deleting a video on Vimeo delete the WordPress post? =

No. When a video leaves the showcase, its post is set back to draft. Nothing is ever deleted by sync.

= Can I edit a synced post? =

Yes — check "Don't overwrite with Vimeo data" in the Vimeo Sync box on the edit screen, or sync will overwrite your changes on its next run.

= How do I show recent videos on my homepage? =

Add the "Parish Videos" block in the editor (choose grid or slider, set the count and an optional heading), or put the shortcode `[parish_videos count="6" layout="slider" title="Recent Homilies"]` anywhere shortcodes work.

= My homepage template won't render post content or shortcodes =

Use the standalone embed: `/video-embed/?layout=slider&count=8` serves just the video slider with no theme chrome. Iframe it from anywhere — `<iframe src="https://yoursite.org/video-embed/?layout=slider&count=8" style="width:100%;height:240px;border:0" loading="lazy" title="Recent videos"></iframe>` — or have an edge worker/CDN fetch and inline it. Tile links navigate the top window, and the page posts its height to the parent (`{ type: "svc-embed-height", height: N }`) if you want auto-resizing.

= Visitors see an outdated page even though the videos updated =

The plugin purges the major page caches (WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, LiteSpeed, SiteGround Optimizer, Cache Enabler, Breeze, Hummingbird, Nginx Helper, Comet Cache, WP Engine, Pantheon) automatically after every sync that changes content, after a plugin update, and after saving settings. If your cache isn't on that list, hook the `svc_purge_page_cache` action and clear it there.

= How do I test pre-release versions on a staging site? =

Tick "Receive beta (pre-release) updates" in the plugin settings. That site will then be offered beta releases as well as stable ones — whichever is newest. Production sites with it unchecked (the default) only ever see stable releases. For per-environment control, an `SVC_UPDATE_CHANNEL` constant in wp-config.php overrides the checkbox, and the `svc_update_channel` filter overrides both.

= What happens on uninstall? =

Plugin options and scheduled events are removed. Video posts and sideloaded media are left in place.

== Changelog ==

= 1.14.0-beta.3 =
* Includes the 1.13.1 security fixes.
* Library titles from Bunny are stored as plain text, like Vimeo's.
* A Bunny collection is only deleted after it has been found and checked to be empty and unlinked.
* The live player starts muted when it switches to a stream by itself, so phones and tablets don't block it. Pressing play still starts it with sound.

= 1.14.0-beta.2 =
* New "Parish Live" block and [parish_live] shortcode: shows the stream when one is on and the latest recording otherwise, with what is next and a countdown on the day. A page left open is switched to live when the stream starts; someone watching a recording is offered the stream instead of losing their place. Set the address under Settings → Live streaming. Needs the parish-stream system.
* /live-embed/ serves the same player on its own, for an iframe on pages the plugin can't reach. Its address never changes.

= 1.14.0-beta.1 =
* Video library: videos can now be hosted in a Bunny Stream library alongside, or instead of, Vimeo. Connect it under Settings (Library ID, API key, CDN hostname — or the BUNNY_STREAM_LIBRARY_ID / BUNNY_STREAM_API_KEY / BUNNY_STREAM_CDN_HOST constants in wp-config.php). A topic linked to a library collection syncs that collection into posts, the same way a Vimeo showcase does; videos in unlinked collections stay in the library without posts.
* New "Video Library" screen: upload videos (resumable, straight from the browser to the library), edit titles and descriptions, replace thumbnails, preview, delete, and manage collections without leaving WordPress.
* New "Move from Vimeo" screen: copy chosen videos from Vimeo into the library, a few at a time, with the transfer size shown before anything is copied. Each post keeps its address, date and thumbnail, and keeps playing from Vimeo until you switch it; switching back is one click. Needs a Vimeo token with the "private" and "video_files" scopes.
* New [parish_video id="…"] shortcode and "Parish Video" block: put a single video — a video post, or a library video with no post — into any post or page.
* Vertical videos: each video's shape is now recorded, and players are sized to it. A tall video gets a tall, centred player (capped on larger screens so the title stays in view) instead of a strip inside a wide box. Thumbnails for tall Vimeo videos are fetched in the video's own shape rather than padded with black bars.
* New "Copy for email" action on the video list, the video edit screen and the Video Library: gives a ready-made picture with a play button (a tall video is shown whole on a blurred backdrop) and a link to the watch page, for pasting into an email newsletter. The link can start the video on arrival (muted) with ?play=1.
* Open Graph / Twitter player tags and the VideoObject JSON-LD now carry each video's real dimensions instead of always 1280×720.

= 1.13.1 =
* Security: a video title containing a script, for example from Vimeo when an admin runs Sync Now, could run on the watch page through its heading or its structured data. Titles from Vimeo are now stored as plain text, the heading drops scripts, and the structured data always keeps the title inside it.
* A password-protected video's full description is no longer readable through the "Read more" address without the password.
* Turning the plugin off and on again no longer leaves /video-embed/, /video-sitemap.xml and the topic pages returning "not found" until Permalinks are saved.

= 1.13.0 =
* Topics: videos are now organized into topics (Videos → Topics), each with its own root-level landing page (/homilies/, /parish-mission/, …) using the split-hero hub layout. A topic with a Vimeo Showcase ID syncs automatically; a topic without one is curated by hand from the video edit screens. The other topics appear as tab links above the browse grid. Existing sites are migrated automatically: the configured showcase becomes the first topic, keeping its landing page URL.
* All single videos now live under /video/<slug>/ — the URL pattern search engines associate with watch pages — regardless of topic. Set up 301 redirects from the old single-video URLs (e.g. with the Redirection plugin); topic landing page URLs are unchanged.
* The [parish_videos] shortcode, the Parish Videos block, and the /video-embed/ endpoint accept a topic="slug" parameter to show a single topic's videos.
* The single-page recirculation grid is scoped to the video's topic, and "Test Connection" now checks every topic's showcase.
* PHP-worker safety: sync runs are mutually exclusive (an expiring lock refuses overlapping runs — hourly cron colliding with Sync Now could previously hold several workers at once), thumbnail downloads time out after 30 seconds instead of five minutes, sideloads are capped at 10 per run (filter: svc_max_thumbnail_sideloads; the rest are picked up on later runs), and per-request options are autoloaded.

= 1.12.0 =
* Single video pages now serve only the first line of the description; the remainder is fetched over a REST endpoint when a visitor clicks "Read more", and is otherwise absent from the page HTML entirely. This makes the served page read as "player plus caption" rather than an article with an embedded video — Google kept classifying the full-text pages' videos as supplementary content. Write descriptions so their first line stands alone as an excerpt. The full description still feeds the VideoObject JSON-LD, social meta, and the video sitemap.

= 1.11.0 =
* Direct video file URLs: on Vimeo plans that expose file links, sync now stores each video's highest-resolution progressive .mp4 and emits it as VideoObject contentUrl and video sitemap content_loc — Google's preferred fetch target for video indexing, so it no longer depends solely on crawling the embedded player. Accounts without file links are unaffected (sync silently retries without the field).
* New "Related Videos" setting controls how many other videos appear at the bottom of single video pages; 0 hides the module, for sites where Google keeps ruling the video "not the main content" because of the equal-prominence thumbnail grid.
* Watch-page player hardening: the embed iframe now carries intrinsic width/height (no 300×150 fallback while CSS loads), loading="eager", and skip-lazy/data-no-lazy markers plus a WP Rocket/AccelerateWP exclusion, so iframe lazy-loading features can never rewrite the player out of the crawled HTML.
* The video sitemap's player_loc now matches the iframe src and JSON-LD embedUrl byte-for-byte (?dnt=1 included).

= 1.10.0 =
* Stronger watch-page signals for Google video indexing, addressing "video is supplementary content" verdicts: the VideoObject now declares mainEntityOfPage; the embed URL is identical across JSON-LD, Open Graph, and the player iframe; and the theme's page-title banner is collapsed to a slim strip on single video pages (at full size it rendered the video's own poster as a half-viewport hero above the player, competing with it as main content — the video title now renders below the player instead, and the strip keeps the theme's floating menu legible). Return false from the svc_suppress_theme_banner filter to keep the full banner.
* The player runs full width on phones and tablets: the theme's 80% reading-measure width is now only applied to video pages at desktop sizes, which also improves the player's mobile prominence for indexing.

= 1.9.0 =
* Single video pages now embed the Vimeo player directly instead of the click-to-play facade, so Google's video indexing recognizes them as watch pages (a facade contains no player element for crawlers, which was causing "page is not a watch page" feedback in Search Console). Preconnect hints offset the performance cost; the facade remains on archive, embeds, and sliders. Return 'facade' from the svc_single_player_mode filter to restore the old behavior.

= 1.8.0 =
* Beta updates are now a settings checkbox — "Receive beta (pre-release) updates" — matching the Parish Events plugin, instead of requiring a wp-config.php constant. The SVC_UPDATE_CHANNEL constant still overrides the checkbox where defined, and the svc_update_channel filter overrides both.

= 1.7.0 =
* Release channels: staging sites can opt into pre-release (beta) versions with define( 'SVC_UPDATE_CHANNEL', 'beta' ) in wp-config.php; production sites only ever see stable releases. The settings page indicates when a site is on the beta channel.
* Releases are now built and published automatically when a version tag is pushed, with a safety check that the tagged code's version matches the tag.

= 1.6.0 =
* Standalone embed endpoint at /video-embed/ (params: layout, count, title): the video collection with its own styles and scripts and no theme chrome, for iframing or edge-worker inlining into pages the plugin can't reach. Links open in the top window; the page reports its height to the parent frame via postMessage; noindex.

= 1.5.0 =
* New "Parish Videos" block and [parish_videos] shortcode to embed recent videos on any page, as a thumbnail grid or a swipeable slider (scroll-snap with arrow buttons; no JS library). Attributes: count (1-24), layout (grid/slider), title.

= 1.4.0 =
* Plugin updates now arrive through the normal WordPress updates screen, powered by GitHub releases (Update URI mechanism, no external service).
* Open Graph and Twitter player tags on single video pages so shared links unfurl as playable video cards; steps aside for Yoast/Rank Math/SEOPress/AIOSEO basics and only adds the video tags they lack. Filterable via svc_social_meta.
* Google video sitemap at /video-sitemap.xml with thumbnails, durations, and publication dates, advertised in robots.txt — submit it in Search Console for video rich results.

= 1.3.2 =
* WP Rocket-based caches (including AccelerateWP) now also get their minified assets and Used CSS (Remove Unused CSS) cleared, not just the page cache — stale optimized CSS was leaving new layouts unstyled for logged-out visitors. Autoptimize's asset cache is cleared too.

= 1.3.1 =
* Page caches are now purged automatically when the plugin changes public pages: after a sync that created, updated, unpublished, or re-thumbnailed anything; once after a plugin update (new templates/styles); and after saving settings. Supports the major cache plugins and hosts, with a svc_purge_page_cache action for anything else.

= 1.3.0 =
* The archive landing page is now a video hub: split hero (player left; "Latest" badge, title, date/duration, short excerpt, and an Up Next list right), a "Browse all" section heading, and duration badges on all thumbnail tiles.

= 1.2.0 =
* Recirculation module at the bottom of single video pages: a thumbnail grid of up to four other recent videos plus a link to the full gallery. Filterable via the svc_related_count hook (return 0 to disable).

= 1.1.0 =
* Generalized for any church: configurable video labels and archive slug.
* Settings moved under the video post type menu, with a Test Connection button.
* The saved Vimeo token is no longer echoed back into the settings form.
* Clearer Vimeo API error messages (401/403/404/429) and a weekly sync option.
* Setup notice in wp-admin until a token and showcase ID are configured.

= 1.0.0 =
* Initial release (as StPACC Video Center).
