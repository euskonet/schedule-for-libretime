=== Schedule for LibreTime ===
Contributors: euskonet
Tags: radio, libretime, schedule, now playing, broadcast
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your LibreTime station's programme schedule and what's on air, natively in your theme. No iframes.

== Description ==

Turn your LibreTime station's schedule into something listeners actually use: right in your WordPress theme, no iframes.

Type the address of your LibreTime server (for example `radio.example.com`) and you are done. Station name, timezone, streams, schedule and what is playing are picked up automatically from LibreTime's public API.

= What you get =

* **Timetable**: this week and next as a TV-guide style grid. Shows running past midnight stay in their day, empty stretches are compressed, and the show on air and the current time are highlighted. On phones it turns into a list by day.
* **Schedule lists**: by day, a week in columns, or a compact "next shows" list for sidebars.
* **On air**: the current show, the track playing and what comes next, with a play button for your stream. As a full block or as a compact pill you can style on each page.

= Made for real stations =

* Hide filler blocks ("Music 03:00", jingles...) with one click, or with a pattern such as `Music*`.
* Shows scheduled as several consecutive blocks are listed once.
* The same, correct times for every visitor, in the station's timezone.
* Fast and resilient: LibreTime is queried from your server and cached. If the station is down, the last schedule keeps showing.
* Works with any theme and with page caches, using your theme's fonts and accent colour.
* Blocks for the block editor, and shortcodes for classic themes and page builders.
* Extras: an iCalendar feed listeners can subscribe to, schema.org data for search engines and JSON endpoints.
* In English, Spanish and Basque.

This plugin is not affiliated with or endorsed by the LibreTime project.

== External services ==

This plugin connects to the LibreTime server that the site administrator enters in Settings → LibreTime Schedule. LibreTime is free, self-hosted radio automation software (https://libretime.org); the server belongs to the station, not to the plugin author.

* What is requested: the public LibreTime API endpoints `/api/station-metadata` (station name, logo, timezone and stream addresses), `/api/week-info` (the schedule), `/api/live-info-v2` (current show and track) and the station logo image.
* When: from your web server, when the settings are saved and whenever the cached copy expires (every 10 minutes by default for the schedule, 30 seconds for live info, 12 hours for station data). Visitors' browsers never contact the LibreTime API directly.
* What is sent: a normal HTTP GET request with a timezone name. The User-Agent header contains the plugin version and your site address. No personal data about visitors is sent.
* Audio stream: when a visitor presses the play button, their browser connects to the stream address announced by LibreTime (or the one set in the settings), which receives the visitor's IP address like any audio stream.

The terms and privacy policy that apply are those of the station that runs the LibreTime server.

== Installation ==

1. Upload the plugin and activate it.
2. In LibreTime, go to Settings → General and enable public access to the schedule ("Public LibreTime API" / "Allow remote websites to access schedule info").
3. In WordPress, go to Settings → LibreTime Schedule, type your LibreTime address (e.g. `radio.example.com`) and save. The box below shows everything that was detected.
4. Untick the filler shows you don't want listed (or add a pattern such as `Music*`).
5. Add the blocks, or the shortcodes, wherever you want.

If your LibreTime is not reachable from your web server, open "Advanced", choose "Custom URLs" and point it to any URL that returns LibreTime `week-info` data (for example a small proxy).

== Frequently Asked Questions ==

= How do I use the shortcodes? =

`[libretime_schedule]` shows the schedule. Attributes:

* `layout`: `list` (default), `week`, `upcoming` or `grid` (timetable)
* `days`: days to show, 1-14 (default 7)
* `limit`: maximum number of shows (0 = no limit; `upcoming` defaults to 5)
* `title`: optional heading
* `show_end` (1), `show_description` (0), `show_images` (0), `show_empty` (1), `link` (1), `hide_past` (1)
* `heading`: tag for the title, `h2`-`h6` or `p` (default `h3`)
* `class`: extra CSS classes
* Timetable only: `weeks` (`2` = this week and next, `1` = this week), `day_start` (`auto`, or the hour the broadcast day starts, 0-23), `timezone_note` (1)

`[libretime_now]` shows what is on air. Attributes:

* `show_track` (1), `show_next` (1), `show_image` (0), `show_player` (1)
* `align`: `left` (default), `center` or `right`
* `design`: empty (standard) or `pill`; with a pill, `shape` (`rounded` or `capsule`), and `background` and `text` set its colours (e.g. `#1d2327`)
* `refresh`: seconds between updates, 0 = off (default 60, minimum 15)
* `label`: replaces "On air"
* `class`: extra CSS classes

Examples: `[libretime_schedule layout="grid"]`, `[libretime_schedule layout="upcoming" limit="5"]`, `[libretime_now]`.

= How do I change the look? =

Everything inherits your theme's typography and colours. The accent colour (used for "Today", "On air" and the play button) is set in the settings, or taken from your theme's palette when it has one (a colour named `primary`, `accent` or `accent-1`). Text on it is white, or near-black when the accent is too light.

For finer control, override these CSS custom properties on `.sflt`: `--sflt-accent`, `--sflt-accent-text`, `--sflt-muted`, `--sflt-line`, `--sflt-gap`, and for the timetable `--sflt-hour` and `--sflt-hour-gap` (height of an hour, and of a compressed hour). Useful classes: `.sflt-item.is-live`, `.sflt-grid-event.is-live`, `.sflt-day.is-today`, `.sflt-now.is-live`.

= Is there an iCalendar feed or an API? =

Yes. Listeners can subscribe to `/wp-json/sflt/v1/schedule.ics` in their calendar app (it can be turned off in the settings). The schedule and what is on air are also available as JSON at `/wp-json/sflt/v1/schedule` and `/wp-json/sflt/v1/now`.

= The settings page says LibreTime refused the request =

Enable public access to the schedule in LibreTime (Settings → General).

= Times are off by one or more hours =

By default the station's timezone (from LibreTime) is used. You can change it under Advanced. The plugin asks LibreTime for times in that timezone, so every visitor sees the same times.

= The play button does not play =

If your site uses https and LibreTime announces an http:// stream (typical for Icecast on port 8000), browsers block it. Enter an https:// address for the same stream in "Stream for the play button".

= Does it work with Airtime? =

Probably: LibreTime keeps Airtime's `week-info` and `live-info` APIs. Only LibreTime is tested.

== Screenshots ==

1. Timetable: this week and next, with the show on air and the current time highlighted.
2. Schedule list and the "On air" block with play button, in the theme's own typography.
3. On phones and in sidebars, the timetable turns into a list by day.
4. Settings: type the server address and everything else is detected. Untick filler shows.
5. Block editor with live preview and options.

== Changelog ==

= 1.7.3 =
* Translations: the "libretime" block keyword is included in the bundled translations. Releases are now blocked if any string is left untranslated.

= 1.7.2 =
* Translations: when the plugin bundles a complete translation for the site's language (Spanish, Basque), it is now used instead of the WordPress.org language pack, which can lag behind new versions and left recent settings in English. Other languages keep using the language pack.

= 1.7.1 =
* Translations: the plugin description on the Plugins screen and the blocks' search keywords are now translated (Spanish, Basque), and help texts point to the settings page by its translated menu name.

= 1.7.0 =
* The pill player has its own colour setting, independent of the accent colour used by the rest of the plugin (text colour and contrast are handled automatically).
* Pill shape: rounded corners (new default) or capsule, chosen on each block or with `shape` in the shortcode.

= 1.6.2 =
* Pill player, more legible: with the default colours its background is adjusted when needed so text keeps a 4.5:1 contrast; the "Next" line is no longer faded; the play button is a ring in the text colour; and each line is cut with an ellipsis, so the pill keeps its shape on phones (the full text is in the tooltip).

= 1.6.1 =
* Timetable: in narrow columns the "On air" badge covered the time and pushed the show name out of view. In the timetable it is now a small pulsing dot (the show on air is already filled with the accent colour); the text remains for screen readers.

= 1.6.0 =
* New "Pill" design for the On air block: a compact capsule whose colours, font size, label, alignment and contents can be set on each block (or with `design="pill"`, `background` and `text` in the shortcode).
* Fix: theme button styles could repaint the play button and hide the "Next week" text of the timetable.

= 1.5.0 =
* While the live stream is playing, the browser asks for confirmation before the page is closed, reloaded or left, so listeners don't cut a programme by accident. Can be turned off in the settings.

= 1.4.0 =
* The note under the timetable can be customised in the settings (e.g. "Times in Bilbao").
* The "On air" block can be aligned left, centre or right from the block toolbar (or with `align` in the shortcode).

= 1.3.3 =
* Timetable: the "On air" badge sits next to the time, so it fits one-hour shows, and the current-time line no longer covers the show on air.
* New icon, banner and screenshots for the plugin directory, and a shorter description.

= 1.3.2 =
* Tested with WordPress 7.2.

= 1.3.1 =
* Timetable: closing line and time at the bottom, so it is clear where the last shows end.

= 1.3.0 =
* New "Timetable (grid)" layout: this week and next as a time grid, like a TV guide. The broadcast day starts after the night gap so shows past midnight stay in their day, long empty stretches are compressed, today and the show on air are highlighted with a line at the current time, and narrow spaces get a list by day.
* Optional note with the timezone the times are shown in (timetable).

= 1.2.0 =
* Shows scheduled as several consecutive blocks (e.g. "Tracks Night" 22:00–23:00, 23:00–00:00...) are listed once, spanning all their parts. Can be turned off in the settings.
* The "On air" block no longer announces the next part of the show on air as the next show.

= 1.1.1 =
* Settings screen and schema.org data now load their scripts through the WordPress script APIs.

= 1.1.0 =
* New setting to change the text of the "On air" badge.
* The accent colour is taken from the theme's palette (block themes) when none is set; text on it turns dark when the accent is too light.
* Play button: spinner while the stream connects, stop icon only once sound is playing, and an error state if the stream cannot be played.
* Play button styles can no longer be overridden by theme button rules.
* The track line no longer repeats the show name, also when the show has a suffix such as "(Repetición)".

= 1.0.0 =
* First release.
