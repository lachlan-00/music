# Ampache API 6 - gap analysis

Where the Music app's Ampache implementation stands against Ampache API 6.9.3 (numeric 693001), and which of the gaps
are worth closing. Everything here was re-verified on 2026-12-17, either against the reference sources or by measuring
a live server (see "How the findings were obtained"). Statements that come from reading code alone are marked as such.

## Sources and method

The reference is the Ampache `develop` tree (commit `da879b40f0`), whose `Api6::$version` is `6.9.3`. It is consulted
read-only. Its API changelog has no 6.9.3 section: the 6.x entries stop at 6.9.2 Build 4 and the later API6 changes
sit inside the 8.x entries, on the lines marked "API6", "API6 and API8" or "ALL".

| Source                            | Used for                                                                            |
| --------------------------------- | ----------------------------------------------------------------------------------- |
| `src/Module/Api/Api6.php`         | `METHOD_LIST`, the definitive action list                                           |
| `Json6_Data.php`, `Xml6_Data.php` | the definitive field builders                                                       |
| `docs/openapi-6.json`             | the API6 contract (183 paths, 23 schemas), pinned to the code by a conformance test |
| `docs/CHANGELOG-API.md`           | the 6.9.3 changes (inside the 8.x entries)                                          |
| `docs/API-Errors.md`              | the `47xx` error codes                                                              |

### How the findings were obtained

| Label    | Meaning                                                                                   |
| -------- | ----------------------------------------------------------------------------------------- |
| measured | observed on a live Nextcloud 31.0.12 test server (contract scenarios or direct API calls) |
| derived  | computed from the reference sources and our code by script                                |
| read     | taken from reading the code only; not run                                                 |

The contract scenarios are `tests/features/Ampache/Api6Contract.feature`. They validate real responses against the
vendored schemas and keep the open gaps in `tests/features/schemas/api6-known-gaps.json`, so that record is the
machine-checked list of the deviations of the objects that the scenarios cover.

## Summary

|                                              | Count |
| -------------------------------------------- | ----- |
| API6 canonical actions (derived)             | 132   |
| Of those implemented here                    | 85    |
| Of those missing                             | 47    |
| Actions we serve in total                    | 92    |
| Served here but not part of API6             | 7     |
| REST aliases defined by API6 (`REST_ACTION`) | 37    |

85 implemented plus 47 missing make the 132 canonical actions; the 92 actions we serve are those 85 and the 7 which
API6 does not have. We report `API6_VERSION = '6.9.3'` (numeric `693001`) since 2026-12-17, which claims the
conformance this document measures, including the open gaps listed in it. The 37 REST aliases (for example
`playlists_create` for `playlist_create`) are listed in the same method map as the canonical actions, so a real
Ampache server accepts them as `?action=` values. None is accepted here.

## Missing actions

Tiering is by client demand. Every missing or unknown action answers "Invalid Request" like the original server: the
code is `405` on API4 and `4705` later, and API6 adds the HTTP status 400 (API4 and API5 answer 200). Measured on
API4, API5 and API6 and covered by `UnsupportedActions.feature`.

### Tier 1 - done

These were the actions a real client was degraded without. All are implemented: `catalogs`, `catalog`, `now_playing`,
`get_lyrics`, `podcast_update`, `url_to_song`, `song_tags`. Notes that still matter:

- `now_playing` reports only the requesting user's own playback, not every user of the instance (the same limit as the
  Subsonic equivalent). An entry expires when the track would have finished.
- `get_lyrics` has no retrieval plugins, so the `plugins` argument is accepted and ignored; only the database source
  can be populated.
- `url_to_song` accepts only a URL produced by our own `stream` action and rejects podcast episode and live stream
  URLs.
- `song_tags` mirrors Ampache's full key set. Keys with no equivalent in our data are always `null`.

### Tier 2 - done

These are implemented: `get_external_metadata`, `search_group`, `podcast_edit`, `podcast_episode_delete`. Notes that
still matter:

- `search_group` runs the same rules over each entity type of the group and leaves out the types which do not support
  the rules, and the labels and users, which we cannot search. The XML output has the full entity elements of the
  other list actions, where the original server writes a short form (`name`, `prefix`, `basename`).
- `podcast_edit` and `podcast_episode_delete` act on the podcasts of the calling user, so the manager role checks of
  the original server do not apply. A deleted episode comes back when the channel is refreshed and its feed still
  lists it.
- `get_external_metadata` asks Last.fm, under the plugin name `lastfm`, while the original server asks the Discogs,
  MusicBrainz and TheAudioDB plugins. It answers an empty result when Last.fm is not configured or knows nothing.

### Tier 3 - not implemented, decided against

These keep answering `4705` ("Invalid Request"). An empty success response is harder for a client to reason about than
an honest "not supported".

- Media types we do not have: `video`, `videos`, `deleted_videos`
- Ampache specific playback: `democratic`, `localplay`, `localplay_songs`
- Ampache specific metadata: `license`, `licenses`, `license_songs`
- Ampache sharing (Nextcloud has its own): `share`, `shares`, `share_create`, `share_edit`, `share_delete`
- Social features: `followers`, `following`, `toggle_follow`, `friends_timeline`, `timeline`, `last_shouts`
- User and system administration: `users`, `user_create`, `user_edit`, `user_delete`, `user_update`, `register`,
  `lost_password`, `preference_create`, `preference_edit`, `preference_delete`, `system_update`
- Smart playlists (to be added when Nextcloud supports them; we have one fixed smart list, "All tracks"):
  `smartlists`, `smartlist`, `smartlist_songs`, `smartlist_delete`
- Deletion history (we keep no records of deleted items): `deleted_songs`, `deleted_podcast_episodes`
- Library maintenance (done with the Nextcloud tools: occ and the admin settings): `catalog_action`, `catalog_file`,
  `catalog_folder`, `update_art`, `update_from_tags`, `update_artist_info`
- Destructive file operations: `song_delete`
- Catalog lifecycle (our catalogs are synthetic): `catalog_add`, `catalog_create`, `catalog_delete`

## Actions we serve that API6 does not

| Actions                   | Status                                                                  |
| ------------------------- | ----------------------------------------------------------------------- |
| `folders`, `folder_songs` | proprietary folder browsing                                             |
| `tag*` (5 actions)        | pre-rename genre actions: `4706` on API5 and API6, still served on API4 |

## Field-level gaps

All object schemas of `openapi-6.json` are now satisfied on API6 by the objects of the main list and detail actions,
which the contract scenarios check against the vendored schemas (songs, albums, artists, genres, labels, live streams
and playlists). The podcast and podcast episode objects are not covered by the scenarios, because the test library has
no podcasts and the scenarios would need a reachable feed; they were checked once by hand against a local RSS feed
with the same validator (measured). The only deviations left in the record are the `total_count` and `md5` properties
of the list responses, see "Protocol-level gaps".

### Fields without real data

The spec requires every property, so API6 responses carry a neutral value for the fields below. Most have no data
behind them, see the notes after the list for those which do. These are the remaining discrepancies with the original
server.

- **song**: `averagerating`, `channels`, `disksubtitle`, `license` (null), `skipcount` (0)
- **album**: `averagerating`, `type`, `barcode`, `catalog_number`, `release_status`, `version` (null),
  `original_year`, `playcount`, `skipcount` (0), `songartists` (empty)
- **artist**: `averagerating`, `summary`, `placeformed` (null), `yearformed`, `playcount`, `skipcount` (0)
- **playlist**: `averagerating` (null)
- **live_stream**: `codec` (null)
- **label**: `art`, `mbid`, `country` (null), `has_art` (false), `active` (true)
- **podcast**: `playcount`, `skipcount` (0)
- **podcast_episode**: `category`, `channels` (null), `rate`, `playcount`, `skipcount` (0), `played` ("0")

Checked against the scanner (`ExtractorGetID3`, `Scanner`) and the tables: `channels`, `disksubtitle`, `barcode`,
`catalog_number`, `release_status`, `version`, label `mbid` and `country`, and the skip counts have no column, so they
need a scanner change, a migration and a rescan. The MusicBrainz ids, `bpm`, ratings and play counts are stored.

### Data we have but do not emit yet

These were listed above as having no data, which was wrong for the following. They are derivable without a migration
and are open gaps, none of them scheduled:

- **album `original_year`** is `0`, while the album search rule `original_year` already compares the earliest track
  year, so output and search disagree.
- **album and artist `playcount`** are `0`; the tracks store `play_count`, which the sum over the children gives.
- **`averagerating`** (song, album, artist, playlist) is `null` while the podcast objects already return the rating.
  Ratings are per user here, so the average of one rating is that rating.
- **album `songartists`** is empty although the artists of the tracks of an album are known.
- **`get_song_tags` `mb_albumartistid`** is `null`; the album artist is an artist with its own MusicBrainz id.
- **album `type`** could be `compilation` for the albums flagged as compilations.

### Behaviour notes

- `addition_time`, `update_time`, `creation_date` and `last_update` come from the `created` and `updated` columns
  every entity has, converted to Unix time.
- `song.catalog` is the integer `1` on API6, the only integer catalog id in the schema. The ids of the catalog actions
  stay the strings `music` and `podcasts`, like `live_stream.catalog` (`music`) and `podcast_episode.catalog`
  (`podcasts`), which the schema defines as strings.
- The property `preciserating` is no longer emitted for albums, artists and podcasts on API6. API4 and API5 keep it.
- On API6 the genre items have only `id` and `name`, song artist references have `prefix` as a string, and
  `album.tracks`, `artist.albums`, `artist.songs` and `podcast.podcast_episode` are empty arrays when the children are
  not included (JSON).
- Podcast `art` is the image URL taken verbatim from the RSS feed, not a URL back into the app. The client's address
  reaches the feed host and our caching is bypassed (read).
- Ampache also flattens each custom `song.metadata` row into extra top-level song keys. We have no custom metadata.

### Handshake and ping (measured)

| Property                          | Handshake                  | Ping    | Reference                |
| --------------------------------- | -------------------------- | ------- | ------------------------ |
| `streamtoken`                     | missing                    | missing | present in both          |
| `users`                           | missing                    | missing | present in both          |
| `server`, `version`, `compatible` | absent                     | present | ping only (`PingMethod`) |
| `username`                        | present                    | present | present in both          |
| `clean`                           | `1970-01-01` until a clean | same    | real last clean time     |

`max_video` is `0` and `videos` is `0`, matching the reference's non-nullable integers. Our stream URLs carry the
session `auth`, so they expire; Ampache's long-lived stream token has no equivalent here.

## Protocol-level gaps

| Behaviour                        | Ours (measured)                             | Reference                                   |
| -------------------------------- | ------------------------------------------- | ------------------------------------------- |
| JSON lists                       | only `{"<type>": [...]}`                    | `total_count` and `md5` on every list       |
| XML lists (read)                 | `total_count` is the result count, no `md5` | `md5` always; some types use a server total |
| Empty result                     | `{"<type>": []}`                            | JSON with `total_count` 0 and `md5`         |
| `album` with `filter=`           | `4704` not found                            | `4710` naming the parameter                 |
| Negative `limit`                 | default limit 5000                          | ignored                                     |
| `handshake` `version=abc` or `2` | serves API 4.4.0                            | "Received Invalid Handshake"                |
| Unsupported action               | `4705`, HTTP 200                            | n/a                                         |

**Accepted gap:** JSON `total_count` and `md5`, and the XML `md5`, will not be implemented. The reference counts the
whole result before `limit` and `offset`, while our mappers slice in SQL, so matching it needs a count query for every
list action. The contract record keeps these properties listed as known gaps.

The handshake row is a deliberate leniency: old clients that send an odd `version` keep working, so it stays as it is.
A negative `offset` and a request without `action` (both fixed on branch `api6-final`) used to fail here.

Error codes are produced by mapping HTTP-style codes through `AmpacheController::mapApiV4ErrorToV5()`. Audited against
the reference `ErrorCodeEnum`: `4701`, `4703`, `4704`, `4705`, `4706`, `4710`, `4742` and `4700` map the same way, and
an unexpected error now reports `4702` (it used to be `5000`). `errorType` is `system` for server configuration,
`account` for authentication and permission, and otherwise the name of the offending parameter; every error measured
here reports `system`, which was not compared further.

## Parameter gaps

Derived from the spec (`x-rpc-mappings` plus each mapped path's parameters), cross-checked against the reference
`Method` classes and our `#[AmpacheAPI]` signatures. The spec merges several REST verbs onto one action, so only gaps
confirmed in the method class are listed.

| Parameter                             | Actions                                     | Status here                            |
| ------------------------------------- | ------------------------------------------- | -------------------------------------- |
| `cond`, `sort`                        | list actions (see below)                    | done on 21, not `stats`, `catalogs`    |
| `show_dupes`                          | `playlists`                                 | not applicable, we have one smart list |
| `hide_search`                         | `index`, `get_indexes`, `list`, `playlists` | done                                   |
| `username`, `user_id`                 | `stats`                                     | only the caller; others get `4703`     |
| `songmbid`, `artistmbid`, `albummbid` | `scrobble`                                  | done: settle several name matches      |
| `user`                                | `record_play`                               | only the caller; others get `4703`     |
| `length`                              | `stream`                                    | accepted, no effect                    |
| `type`                                | `playlist_create`, `playlist_edit`          | ignored, playlists are private         |
| `plugins`                             | `get_lyrics`                                | accepted, no effect                    |

`cond` and `sort` work on `songs`, `albums`, `artists`, `playlists`, `user_playlists`, `podcasts`, `podcast_episodes`,
`genres`, `live_streams`, `labels`, `index`, `get_indexes`, `list`, `browse`, `album_songs`, `artist_albums`,
`artist_songs`, `genre_songs`, `genre_albums`, `genre_artists` and `label_artists`, as an allowlist. Sort criteria:
`name`, `title`, `id`, `addition_time`, plus `artist` (songs, albums), `rating` (songs, albums, artists, playlists,
podcasts) and `total_count`, `last_played` (songs); an unknown criterion is ignored. Conditions: `like`,
`alpha_match`, `exact_match`, `equal`, `add_gt`, `add_lt`, `update_gt`, `update_lt`; other keys are ignored, and a
dedicated argument (`filter`, `add`, `update`) takes precedence. `list` and `browse` sort only by name, age and
rating, as they read the names and ids alone. The actions listing the children of one entity (`album_songs`,
`artist_albums`, ...) have a fixed query order, so with `sort` or `cond` they read the whole set of children and
order, filter and page it in memory. `artist_songs` with `top50` ignores both. Still without them: `stats` (its
filters define the order) and `catalogs` (two fixed entries).

Argument aliases are handled by `PARAM_ALIASES` in `AmpacheController::dispatch()` and are complete against the
reference: `id` or `filter` for `flag`, `rate`, `record_play`, `stream`, `download`, `get_art`; `filter` or `id` for
`update_podcast` and `podcast_update`; `song` or `id` for `playlist_add_song`; `id`/`song` and `type`/`object_type`
for `playlist_add`. `user` accepts `filter` before `username`, and `search_songs` accepts `rule_1_input` before
`filter`.

## 6.9.3 behaviour changes

The API6 and "ALL" entries of the reference's 8.x changelog (96 entries), compared with our behaviour.

### Fixed on branch `api6-final` (measured before and after)

- `playlist_create` refuses an empty `name` and an unknown `type` (`private` and `public` are accepted, but every
  playlist stays private).
- `flag` refuses a value that is not a boolean, and the `type` of `flag` and `rate` is case insensitive.
- `search` and `advanced_search` with `type=album_disk` give an empty result instead of an error.
- `live_stream_create` and `live_stream_edit` refuse an invalid `url` or `site_url`.
- `playlist_generate` with an album or artist that does not exist, or any other empty result, no longer fails with an
  HTTP 500.
- Errors about a faulty parameter report that parameter as the `errorType`, like on the original server.
- `genre_songs`, `genre_albums` and `genre_artists` answer `4704` for a genre which does not exist.
- A disabled Nextcloud account is refused at the handshake and on every call of an older session (`4701`).
- `ping` with a `version` switches the session to that API version, a value which is not a version is ignored.
- `stats` with the `username` or `user_id` of another user is refused (`4703`), like `user`.

### Verified to agree (measured)

| Behaviour                                                               | Result                                               |
| ----------------------------------------------------------------------- | ---------------------------------------------------- |
| `rate` clamps to 0-5                                                    | `rating=127` stored as 5                             |
| `get_art` unknown id answers 404                                        | HTTP 404, JSON message                               |
| Playlist actions on a missing playlist                                  | `4704` not found                                     |
| `goodbye` ends the session                                              | later calls answer `4701`, also with a Bearer header |
| `playlist_edit` refuses an unknown owner or type                        | `4710` "Nothing was changed"                         |
| `playlist_edit` with a missing song in `items`                          | `4704`, the playlist is left intact                  |
| `playlist_remove_song` naming nothing                                   | `4710`                                               |
| `bookmark_create` returns the bookmark                                  | the created bookmark                                 |
| `bookmark_edit` without `client`                                        | keeps the stored client                              |
| `ping` without `version`                                                | leaves the session version alone                     |
| Missing required parameter on API5 and API6                             | `errorType` `system` (only API8 names the parameter) |
| `stats` filters `flagged`, `highest`, `frequent`, `recent`, `forgotten` | all answer                                           |

`flag` has no `date` argument, so a future date cannot pin a favourite to the top of newest lists. The `other_user`
rule of the song search (operators 7 to 9) compares the ratings of other users, which this app does not expose, so it
is not applicable.

### Open items, measured

- The sort criteria added in 6.9.3 (`creation_date` of playlists, `total_skip` of albums, artists and podcasts,
  `last_update` of artists) are accepted and ignored, because `sort` supports only the criteria listed above.
- The `artist` condition of the playlists `cond` is ignored, as is every `cond` key outside the supported list.
- The stats filters `flagged`, `highest`, `frequent`, `recent`, `forgotten` and `random` all answer, and `flagged` and
  `highest` list a song after it was flagged or rated 5. The XML `total_count` is the result count, see "Protocol-
  level gaps".
- `get_lyrics` accepts `plugins` and ignores it, as we have no plugins, and `song_tags`, `get_lyrics` and
  `url_to_song` answer `4704` or `4710` for an id or a URL which does not exist. We have no disabled songs, so the
  disabled song rules do not apply.

### Not applicable

These entries concern actions in Tier 3 or features we do not have: `users` access filters, `user_edit`,
`user_create`, `lost_password`, `toggle_follow`, `timeline`, `friends_timeline`, `last_shouts`, `democratic`,
`share_edit`, `shares`, `localplay`, `podcast_episode_delete` and `update_podcast` access checks, `catalog_action`
`scan_catalog_folders`, `catalog_file` and `catalog_folder` path confinement, `preference_edit`, the
`api_force_version` preference, the `allow_personal_info_recent` opt-out, garbage collected counts, `random` and
everything marked API8 only.

## Assessment: adding API8

A planning assessment, not a conformance measurement: the Ampache reference (`Api::$version` 8.6.0, numeric `860000`,
`Api::DEFAULT_VERSION = 8`) was read and compared with this implementation, nothing of API8 has been built. The
sources are `src/Module/Api/Api.php` (the API8 method list), `docs/openapi.json` (216 REST paths, 159 schemas), the
8.x entries of `docs/CHANGELOG-API.md` and `docs/openapi-6.json` for the API6 side of each comparison. API8 is served
by Ampache 8 only; Ampache 7 serves API3 to API6, so every client written for Ampache 7 and earlier keeps using API6
or older.

### Size of the step

|                                        | API6                                              | API8                              |
| -------------------------------------- | ------------------------------------------------- | --------------------------------- |
| Actions in the method list             | 132                                               | 164                               |
| Of those implemented here              | 85                                                | 84                                |
| Missing here                           | 47                                                | 80                                |
| Actions new in API8                    | -                                                 | 34                                |
| Actions API8 renamed or dropped        | `get_indexes`, `playlist_add_song`, `user_update` | same three, under their new names |
| REST paths in the OpenAPI document     | 183                                               | 216                               |
| Object schemas in the OpenAPI document | 23                                                | 159                               |

Of the 80 missing actions, 46 are the ones already decided against for API6 (administration, sharing, social,
localplay, video, smart lists and the like), so the real new work is the 34 actions that API8 adds. API8 also renames
three actions: `index` and `list` replace `get_indexes`, `playlist_add` replaces `playlist_add_song` and `user_edit`
replaces `user_update`. We serve the old names and the new ones exist already for the first two, so only the dispatch
of the old names per version needs care. We serve `folder_songs`, which API8 does not have.

### The 34 new actions

- **Small, the data exists** (`playlist_remove`, `podcast_episode_update`, `random`): aliases and the existing stream
  and podcast code.
- **Album disks** (`album_disks`, `album_disk`, `album_disk_songs`, and `album_disk` as a type of `index`, `list`,
  `browse`, `stats`, `get_art`, `rate`, `flag`): medium, a disk needs an id of its own, see the problems below.
- **Play queues** (`play_queue_save`, `play_queue`, `play_queues`, `play_queue_edit`, `play_queue_remove`,
  `play_queue_delete`): medium, named queues per client with numeric ids, where we keep one JSON value per user.
- **Collections** (`collections`, `collection`, `collection_items`, `collection_create`, `collection_edit`,
  `collection_delete`, `collection_add`, `collection_remove`): large, new tables with ordered members of mixed types,
  and art.
- **Playlist folders** (`playlist_folders`, `playlist_folder`, `playlist_folder_items`, `playlist_folder_create`,
  `playlist_folder_edit`, `playlist_folder_delete`, `playlist_folder_add`, `playlist_folder_remove`): large, new
  tables holding a per-user tree.
- **Smart lists** (`smartlist_create`, `smartlist_edit`): blocked, Nextcloud has no smart lists.
- **`sonic_match`**: trivial, the reference itself answers `4703` when no analysis plugin is enabled.
- **`upload`**: large, it adds a file to the library folder through the API with the Nextcloud permissions.
- **Quick connect** (`quickconnect_initiate`, `quickconnect_status`): undecided, a device pairing flow.

### Changes to the existing objects

Compared with `openapi-6.json`, the API8 schemas change these object properties, the rest being identical:

| Object                            | Added                                    | Changed                                            |
| --------------------------------- | ---------------------------------------- | -------------------------------------------------- |
| song                              | `bpm`, `last_played`, `metadata`, `mood` | `catalog` is a string, four stream fields nullable |
| album                             | `catalog`, `last_played`                 | none                                               |
| album_disk (new object)           | 32 properties                            | -                                                  |
| playlist                          | `playlist_folder_id`, `..._sort_order`   | `user` is a summary object                         |
| podcast                           | `catalog`                                | none                                               |
| podcast_episode                   | `last_played`                            | two fields not null                                |
| video                             | `catalog`, `last_played`                 | none                                               |
| artist, genre, label, live_stream | none                                     | none                                               |

We have `bpm` and the play times already. `mood` has no data behind it, but the changelog says the list stays empty
for files without a mood tag, so an empty list is a valid answer. `metadata` is a map of string tags, which our
`song_tags` data can fill. `catalog` becomes a string in API8, and our catalog ids are already the strings `music` and
`podcasts`, which the decision for API6 left open. The new objects `album_disk`, `collection`, `playlist_folder` and
`play_queue` come with their actions. The 8.6.0 additions marked "API6 and API8" are in `openapi-6.json` and already
pass our contract test.

### Protocol changes

| Area                    | API8                                            | Here today                                   |
| ----------------------- | ----------------------------------------------- | -------------------------------------------- |
| Version                 | `8` joins 3 to 6, `7` is rejected, default 8    | majors 4 to 6, default from an admin setting |
| Numeric version         | `860000` (8.6.0)                                | fixed `693001` for API6                      |
| HTTP status of an error | real codes (400, 401, 403, 404, 410, 500)       | 200; API6 adds 400, 410 for unknown actions  |
| Empty result            | HTTP 404                                        | HTTP 200, empty list                         |
| `total_count`, `md5`    | required in every list response                 | absent from JSON (accepted API6 gap)         |
| XML `total_count`       | size of the result, not of the library          | size of the returned page                    |
| Request body            | JSON for POST, PUT, PATCH, DELETE               | JSON for POST; the others answer 405         |
| REST paths              | 216 under `/rest/{version}/{format}`, RPC stays | RPC endpoints only                           |
| Secrets                 | passwords and `auth` belong in a body           | accepted in query and body                   |
| Units                   | `maxbitrate`, `bitrate` in bits per second      | to be checked                                |
| `browse` `catalog`      | optional filter                                 | already optional                             |
| Object ids              | strings                                         | strings                                      |

### Problems and issues to prepare for

- **`total_count` and `md5` become mandatory.** In the API8 schemas every list response requires both. The `md5` is a
  hash of the full, unpaged result and `total_count` the size of that result, so each list action must know the
  unpaged result. That is the count query per list action which was the reason to accept the gap for API6. For API8
  the gap cannot stay open if conformance is claimed. The options are a counting query on every list, or serving API8
  without claiming it validates.
- **HTTP status codes touch every action.** Errors map to HTTP codes (we have the mapping of the codes already), and
  an empty list becomes HTTP 404. The second one changes the outcome of every list action for a client, and the
  response builder has to know when a result is "empty" for each shape.
- **The REST surface.** The OpenAPI document describes REST paths, while the RPC calls keep working. Nextcloud routes
  are declared one by one, so REST needs a catch-all route and a table which maps a path and verb to an action. The
  `x-rpc-mappings` of the document provide that table, but PUT, PATCH and DELETE have to be accepted by the controller
  and the middleware, which refuse them today. Serving only the RPC surface first is allowed by the reference.
- **Album disks need ids.** An album disk has its own id space ("an album id and an album_disk id of the same number
  are different objects"). We have the disk number on the tracks only, so a disk id has to be derived (for example
  from the album id and the disk number) and resolved back everywhere an object id is accepted: `index`, `list`,
  `browse`, `stats`, `get_art`, `rate`, `flag`, `random`, `share`. The per-user `album_group` preference decides in
  Ampache whether disks or albums are the browsing unit; we have no such preference.
- **New tables for collections, playlist folders and play queues.** They need migrations, entities, mappers and the
  per-user visibility rules (another user's object reports "not found" rather than "access denied"). Play queues can
  reuse the Subsonic play queue, which is one JSON value per user today, and would have to grow ids, names and several
  queues per user.
- **Version dispatch.** `apiMajorVersion()` clamps to 4..6, the version strings and the session version, the 6-digit
  form, `ping` and the handshake all need an 8 branch, and the default version (an admin setting here) has to stay
  what old clients expect rather than follow the reference to 8. The rule that version 7 is rejected must not leak
  into API6 requests.
- **Two output formats per object.** The reference renders API8 through `Json8_Data` and `Xml8_Data`, apart from the
  API6 builders, and the XML and JSON of API8 were unified to the same field set. Our `render*()` methods post-process
  for API6 only when `apiMajorVersion() > 5`; API8 would need its own post-processing and a decision on whether the
  XML shape follows the changelog ("`bookmark` owner is `<owner>`, `video` has no duplicate `<name>`" and so on).
- **The contract test needs the API8 schemas.** The validator supports `$ref`, `type`, `nullable`, `properties`,
  `required`, `items` and `oneOf`, which covers `openapi.json` except one `allOf`. 159 schemas have to be vendored and
  a known-gaps record kept, as for API6. The request side (the REST bodies) would still be untested.
- **Features without a Nextcloud counterpart.** Smart lists (`smartlist_create`, `smartlist_edit`), sonic analysis,
  quick connect and the user, catalog and share administration are not available or are handled by Nextcloud, as
  decided for API6. They would answer `4705` or `4703` like the reference does without the feature.
- **Upload goes through the Nextcloud permission model.** The reference checks an `allow_upload` preference, an access
  level and a catalog preference. Here a file would have to be written into the user's music folder with the Nextcloud
  file API, and the scanner would have to pick it up, which is a security-relevant feature to design first.
- **The reference moves.** API8 is at 8.6.0 and the 8.x entries show about one release every few weeks, each with a
  long "Fixed" list. Pinning the OpenAPI document by checksum, as the Subsonic notes do, is needed before an audit.

### Suggested order

- **Step 1.** A decision about `total_count` and `md5`, because it affects every list action and the API6 gap with it.
- **Step 2.** API8 version dispatch with the API6 output reused, `index`/`list` naming and the three renames; the
  small actions `playlist_remove`, `podcast_episode_update`, `random` and `sonic_match` answering `4703`.
- **Step 3.** The new object properties (`catalog` as a string, `mood`, `metadata`, `last_played` on albums) and the
  HTTP status codes, with the API8 schemas vendored into the contract test.
- **Step 4.** Album disks and the play queues.
- **Step 5.** Collections and playlist folders, only if a client asks for them.
- **Step 6.** REST routing, last, as the RPC surface remains valid.

Decisions needed from the owner before this starts: whether API8 is wanted at all while Ampache 7 serves only API6, '
whether `total_count` and `md5` will be implemented, whether collections, playlist folders and upload are in scope,
and ' whether the default version of a request without one should stay as it is.

## Regenerating the findings

After closing a gap, remove its lines from `tests/features/schemas/api6-known-gaps.json` (the scenarios fail until you
do). To refresh the record against a running test server:

```bash
tests/start-test-server-docker.sh
tests/start-test-server-docker.sh sync     # after every PHP change
API6_CONTRACT_RECORD=1 vendor/bin/behat -c tests/behat.yml.ci_tests --suite=Ampache --tags=@api6-contract
```

Review the diff of the record before committing it: a new line is either a regression or a new finding.

The action diff compares `Api6::METHOD_LIST` (resolved through each method class's `ACTION` constant) with the methods
of `AmpacheController` that carry the `AmpacheAPI` attribute. Ours are:

```bash
grep -B1 'protected function ' lib/Controller/AmpacheController.php | grep -A1 'AmpacheAPI' \
    | grep 'protected function' | sed -E 's/^\s*protected function ([a-zA-Z0-9_]+).*/\1/' | sort -u
```

The canonical list needs a short script, because the class names do not map mechanically to the action strings and
some constants are inherited from an `Abstract*` parent. Run it from the root of the Ampache checkout:

```python
import re, glob

text = open('src/Module/Api/Api6.php', encoding='utf-8').read()
body = re.search(r'METHOD_LIST\s*=\s*\[(.*?)\n\s*\];', text, re.S).group(1)

classes = {m.group(1) for line in body.splitlines()
           if (m := re.search(r'Method\\(.*?)::ACTION\s*=>', line))}

actions = set()
for cls in classes:
    filename = cls.split('\\')[-1] + '.php'
    for path in glob.glob('src/Module/Api/Method/**/' + filename, recursive=True):
        content = open(path, encoding='utf-8').read()
        if m := re.search(r"public const string ACTION\s*=\s*'([^']+)'", content):
            actions.add(m.group(1))
            break

print(len(actions))  # 132
```

Compare the sorted output with the list above using `comm -12`, `comm -23` and `comm -13` to get the implemented,
missing and extra sets. The per-action parameter comparison is the union of the `x-rpc-mappings` query parameters and
each mapped path's `parameters` and `requestBody` in `docs/openapi-6.json`, against the signatures of our
`#[AmpacheAPI]` methods.
