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

The spec requires every property, so API6 responses carry a neutral value for the fields below, which we have no data
for. These are the remaining discrepancies with the original server.

- **song**: `averagerating`, `channels`, `disksubtitle`, `license` (null), `skipcount` (0)
- **album**: `averagerating`, `type`, `barcode`, `catalog_number`, `release_status`, `version` (null),
  `original_year`, `playcount`, `skipcount` (0), `songartists` (empty)
- **artist**: `averagerating`, `summary`, `placeformed` (null), `yearformed`, `playcount`, `skipcount` (0)
- **playlist**: `averagerating` (null)
- **live_stream**: `codec` (null)
- **label**: `art`, `mbid`, `country` (null), `has_art` (false), `active` (true)
- **podcast**: `playcount`, `skipcount` (0)
- **podcast_episode**: `category`, `channels` (null), `rate`, `playcount`, `skipcount` (0), `played` ("0")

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

| Parameter                             | Actions                                     | Status here                                     |
| ------------------------------------- | ------------------------------------------- | ----------------------------------------------- |
| `cond`, `sort`                        | list actions (see below)                    | done on 21, not `stats`, `catalogs`             |
| `show_dupes`                          | `playlists`                                 | not applicable, we have one smart list          |
| `hide_search`                         | `index`, `get_indexes`, `list`, `playlists` | done                                            |
| `username`, `user_id`                 | `stats`                                     | only the caller; others get `4703`              |
| `songmbid`, `artistmbid`, `albummbid` | `scrobble`                                  | `songmbid` settles name matches; others ignored |
| `user`                                | `record_play`                               | only the caller; others get `4703`              |
| `length`                              | `stream`                                    | accepted, no effect                             |
| `type`                                | `playlist_create`, `playlist_edit`          | ignored, playlists are private                  |
| `plugins`                             | `get_lyrics`                                | accepted, no effect                             |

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
