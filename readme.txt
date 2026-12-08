=== Schedule for LibreTime ===
Contributors: euskonet
Tags: radio, libretime, schedule, now playing, broadcast
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your LibreTime station's programme schedule and what's on air, natively in your theme. No iframes.

== Description ==

Type the address of your LibreTime server (for example `radio.example.com`) and that's it: the plugin finds out the station name, logo, timezone, streams, schedule and now-playing information by itself, using LibreTime's public API.

It displays:

* **Programme schedule**: a timetable grid (this week and next, like a TV guide), a list by day, a week view in columns, or a compact "next shows" list.
* **On air**: the current show, the track playing (from LibreTime live info), what's next and a play button for your stream, refreshed automatically.

Works with any theme: markup is plain HTML that inherits your fonts and colours. The accent colour is taken from your theme's palette when it has one (block themes), or can be set in the settings.

Features:

* Zero-configuration: enter `radio.example.com`; https/http, station name, timezone and streams are detected.
* Shows split into several consecutive blocks in LibreTime are listed once.
* Hide filler blocks ("Music 03:00", jingles...) with one click, or with patterns like `Music*` for future ones.
* Blocks ("LibreTime Schedule", "LibreTime On Air") with live preview, also usable in widget areas.
* Shortcodes for classic themes and page builders: `[libretime_schedule]`, `[libretime_now]`.
* Server-side fetching with caching: visitors never hit your LibreTime server, and if the station is down the last good copy keeps being shown.
* Correct times for every visitor: shows are requested and displayed in one configurable timezone.
* Compatible with full-page caches: a tiny script (no dependencies) keeps the "On air" marker current and hides finished shows.
* schema.org `BroadcastEvent` data for search engines.
* iCalendar feed listeners can subscribe to: `/wp-json/sflt/v1/schedule.ics`.
* Public JSON endpoints: `/wp-json/sflt/v1/schedule` and `/wp-json/sflt/v1/now`.
* Translations: English, Spanish (es_ES), Basque (eu).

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

== Shortcodes ==

`[libretime_schedule]` attributes:

* `layout`: `list` (default), `week`, `upcoming` or `grid` (timetable)
* `days`: days to show, 1-14 (default 7)
* `limit`: maximum number of shows (0 = no limit; `upcoming` defaults to 5)
* `title`: optional heading
* `show_end` (1), `show_description` (0), `show_images` (0), `show_empty` (1), `link` (1), `hide_past` (1)
* `heading`: tag for the title, `h2`-`h6` or `p` (default `h3`)
* `class`: extra CSS classes
* Timetable only: `weeks` (`2` = this week and next, `1` = this week), `day_start` (`auto`, or the hour the broadcast day starts, 0–23), `timezone_note` (1)

The timetable starts the broadcast day after the night gap, so a show running past midnight stays in the column of the day it started; long empty stretches are drawn compressed; in narrow spaces (phones, sidebars) it turns into a list by day.

`[libretime_now]` attributes:

* `show_track` (1), `show_next` (1), `show_image` (0), `show_player` (1)
* `refresh`: seconds between updates, 0 = off (default 60, minimum 15)
* `label`: replaces "On air"
* `class`: extra CSS classes

== Styling ==

The accent colour comes from the setting, else from your theme's palette (a colour named `primary`, `accent` or `accent-1`); text on it is white, or near-black when the accent is too light. You can also override these CSS custom properties on `.sflt`: `--sflt-accent`, `--sflt-accent-text`, `--sflt-muted`, `--sflt-line`, `--sflt-gap`. Classes worth knowing: `.sflt-item.is-live`, `.sflt-day.is-today`, `.sflt-now.is-live`.

== Frequently Asked Questions ==

= The settings page says LibreTime refused the request =

Enable public access to the schedule in LibreTime (Settings → General).

= Times are off by one or more hours =

By default the station's timezone (from LibreTime) is used. You can change it under Advanced. The plugin asks LibreTime for times in that timezone, so every visitor sees the same times.

= The play button does not play =

If your site uses https and LibreTime announces an http:// stream (typical for Icecast on port 8000), browsers block it. Enter an https:// address for the same stream in "Stream for the play button".

= Does it work with Airtime? =

Probably: LibreTime keeps Airtime's `week-info` and `live-info` APIs. Only LibreTime is tested.

== Screenshots ==

1. Schedule and "On air" with play button, inheriting the theme's typography.
2. Week layout.
3. Settings: type the server address, everything else is detected. Untick filler shows.
4. Block editor with live preview and options.

== Changelog ==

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
