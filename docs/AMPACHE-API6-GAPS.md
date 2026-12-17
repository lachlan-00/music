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
machine-checked source for the object tables below.

## Summary

|                                              | Count |
| -------------------------------------------- | ----- |
| API6 canonical actions (derived)             | 132   |
| Implemented here                             | 88    |
| Missing                                      | 51    |
| Implemented here but not part of API6        | 7     |
| REST aliases defined by API6 (`REST_ACTION`) | 37    |

88 and 51 do not add up to 132 because 7 of our actions are outside API6. We report `API6_VERSION = '6.8.0'`; the
target is `6.9.3`. The 37 REST aliases (for example `playlists_create` for `playlist_create`) only exist for Ampache's
REST rewrite. They work as `?action=` values on a real Ampache server and none is accepted here.

## Missing actions

Tiering is by client demand. Every missing action currently answers `4705` ("Action not supported") with HTTP 200
(measured on all of the Tier 2 and Tier 3 actions probed).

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

### Tier 2 - implementable, no strong client pressure

- `deleted_songs`, `deleted_podcast_episodes`: incremental-sync clients use them to prune caches. They need a data
  model change, because we keep no tombstones.
- `smartlists`, `smartlist`, `smartlist_songs`, `smartlist_delete`: `user_smartlists` and `playlist_generate` exist
  and the only smart list is "All tracks", so these would be thin.
- `catalog_action`, `catalog_file`, `catalog_folder`, `update_art`, `update_from_tags`, `update_artist_info`: rescan
  shaped. They need a permission model; Ampache gates them on manager roles and we have none.
- `get_external_metadata` (we have `LastfmService`), `search_group`, `podcast_edit`, `podcast_episode_delete`.

### Tier 3 - no meaningful Nextcloud equivalent

These keep answering `4705`. An empty success response is harder for a client to reason about than an honest "not
supported".

- Media types we do not have: `video`, `videos`, `deleted_videos`
- Ampache specific playback: `democratic`, `localplay`, `localplay_songs`
- Ampache specific metadata: `license`, `licenses`, `license_songs`
- Ampache sharing (Nextcloud has its own): `share`, `shares`, `share_create`, `share_edit`, `share_delete`
- Social features: `followers`, `following`, `toggle_follow`, `friends_timeline`, `timeline`, `last_shouts`
- User and system administration: `users`, `user_create`, `user_edit`, `user_delete`, `user_update`, `register`,
  `lost_password`, `preference_create`, `preference_edit`, `preference_delete`, `system_update`
- Destructive file operations: `song_delete`
- Catalog lifecycle (our catalogs are synthetic): `catalog_add`, `catalog_create`, `catalog_delete`

## Actions we serve that API6 does not

| Actions                   | Status                                                                  |
| ------------------------- | ----------------------------------------------------------------------- |
| `folders`, `folder_songs` | proprietary folder browsing                                             |
| `tag*` (5 actions)        | pre-rename genre actions: `4706` on API5 and API6, still served on API4 |

## Field-level gaps

Measured with the contract scenarios on API6 against the `openapi-6.json` schemas. The spec marks every property
`required` and `additionalProperties: false`, so a missing property and an undeclared one are both deviations. The
reference always emits a property, with `null`, `0`, `""` or `[]` where it has no value.

### Missing and undeclared properties (measured)

- **song**: missing `addition_time`, `averagerating`, `catalog`, `channels`, `disksubtitle`, `license`, `skipcount`,
  `update_time`; undeclared none
- **album**: missing `addition_time`, `averagerating`, `barcode`, `catalog_number`, `original_year`, `playcount`,
  `release_status`, `skipcount`, `type`, `version`; undeclared `preciserating`
- **artist**: missing `addition_time`, `averagerating`, `last_update`, `placeformed`, `playcount`, `skipcount`,
  `summary`, `yearformed`; undeclared `preciserating`
- **playlist**: missing `averagerating`, `creation_date`, `time`; undeclared none
- **live_stream**: missing `catalog`, `codec`; undeclared none
- **label**: missing `active`, `art`, `country`, `creation_date`, `has_art`, `mbid`; undeclared none

### Not measured because the test library has no data

Podcasts and podcast episodes could not be measured, so these come from reading `PodcastChannel::toAmpacheApi` and
`PodcastEpisode::toAmpacheApi` against the schemas (read).

- **podcast**: missing `generator`, `episodecount`, `playcount`, `skipcount`; undeclared `preciserating`
- **podcast_episode**: missing `podcast`, `category`, `rate`, `channels`, `playcount`, `played`, `addition_time`,
  `update_time`, `guid`, `skipcount`; undeclared `preciserating`

### Wrong values inside objects (measured)

| Object | Path                   | Deviation              |
| ------ | ---------------------- | ---------------------- |
| song   | `$.albumartist.prefix` | null, must be a string |
| song   | `$.artist.prefix`      | null, must be a string |
| song   | `$.artists[].prefix`   | null, must be a string |
| song   | `$.genre[]`            | extra `count`          |
| album  | `$.genre[]`            | extra `count`          |
| album  | `$.tracks`             | null, must be an array |
| artist | `$.albums`             | null, must be an array |
| artist | `$.genre[]`            | extra `count`          |
| artist | `$.songs`              | null, must be an array |
| label  | `$.external_link`      | null, must be a string |

- `genre[]` items must be exactly `{id, name}`; we add `count` on song, album and artist.
- Song `artist`, `albumartist` and `artists[]` references need `prefix` to be a string (`""`), while the album's
  `artist` reference allows `null`.
- `album.tracks`, `artist.albums` and `artist.songs` must be `[]` when the children are not included.
- `label.external_link` must be a string.

### Notes on the data behind the missing fields

- Every entity extends `Entity`, which holds `created` and `updated`, so `addition_time`, `update_time` and
  `creation_date` need no migration (read). `PodcastEpisode` has a `guid` (read).
- We store no skip counts, and no album or artist play counts (those would be aggregates over tracks). We also store
  no `catalog_number`, `barcode`, `release_status`, `version`, `original_year` or release `type` on albums,
  `yearformed` or `placeformed` on artists, `license` or `channels` on songs, and no label `mbid`, `country` or
  `active` (read). Until storage exists, emit the schema's neutral value rather than omit the field.
- A song's `catalog` is an integer on API6 (a string on API8). Our only catalogs are the synthetic `music` and
  `podcasts`, so a numeric id for the music catalog has to be chosen.
- `live_stream` needs `codec` and `catalog`. The `art` and `has_art` properties we emit are required by the 6.9.3
  schema and stay. Radio stations carry no codec, so it has to be derived or `null`.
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

| Parameter                             | Actions                            | Status here                               |
| ------------------------------------- | ---------------------------------- | ----------------------------------------- |
| `cond`, `sort`                        | browse lists (see below)           | partly done: a subset on 9 actions        |
| `show_dupes`                          | `playlists`                        | unsupported                               |
| `hide_search`                         | `index`, `list`, `playlists`       | only `playlists` has it                   |
| `add`, `update`                       | `labels`, `live_streams`           | other lists have them                     |
| `username`, `user_id`                 | `stats`                            | accepted, answers for the caller          |
| `songmbid`, `artistmbid`, `albummbid` | `scrobble`                         | unsupported                               |
| `user`                                | `record_play`                      | unsupported                               |
| `length`                              | `stream`                           | ignored                                   |
| `include` comma list                  | `albums`                           | broken: `songs,artists` gives null tracks |
| `filter`, `limit`, `offset`           | `bookmarks`                        | only `include` accepted                   |
| `offset`, `limit`                     | `now_playing`                      | not in the signature                      |
| `type`                                | `playlist_create`, `playlist_edit` | ignored, playlists are private            |
| `state=pause`                         | `player`                           | `4710`; reference clears now playing      |
| `plugins`                             | `get_lyrics`                       | accepted, no effect                       |

`cond` and `sort` work on `songs`, `albums`, `artists`, `playlists`, `podcasts`, `genres`, `live_streams`, `labels`
and `index`, as an allowlist. Sort criteria: `name`, `title`, `id`, `addition_time`, plus `artist` (songs, albums),
`rating` (songs, albums, artists, playlists, podcasts) and `total_count`, `last_played` (songs); an unknown criterion
is ignored. Conditions: `like`, `alpha_match`, `exact_match`, `equal`, `add_gt`, `add_lt`, `update_gt`, `update_lt`;
other keys are ignored, and a dedicated argument (`filter`, `add`, `update`) takes precedence. Still without them:
`list`, `browse`, `get_indexes`, `album_songs`, `artist_albums`, `artist_songs`, `genre_*`, `label_artists`,
`user_playlists`, `stats` and `catalogs`.

Argument aliases are handled by `PARAM_ALIASES` in `AmpacheController::dispatch()` and are complete against the
reference: `id` or `filter` for `flag`, `rate`, `record_play`, `stream`, `download`, `get_art`; `filter` or `id` for
`update_podcast` and `podcast_update`; `song` or `id` for `playlist_add_song`; `id`/`song` and `type`/`object_type`
for `playlist_add`. `user` accepts `filter` before `username`, and `search_songs` accepts `rule_1_input` before
`filter`.

## 6.9.3 behaviour changes

The API6 and "ALL" entries of the reference's 8.x changelog (96 entries), compared with our behaviour.

### Verified differences (measured)

| Change in the reference                       | Ours                          |
| --------------------------------------------- | ----------------------------- |
| `playlist_create` refuses an empty `name`     | creates it; `type` ignored    |
| `flag` refuses a non-boolean                  | `flag=maybe` removes the flag |
| `type` is case insensitive (`Song`)           | `4710` on `rate` and `flag`   |
| `type=album_disk` search returns empty        | `4710` unsupported type       |
| `live_stream_create` refuses a bad `site_url` | stored as given               |
| `player` accepts `state=pause`                | `4710` invalid state          |
| `albums` `include` takes a comma list         | only a single value works     |

### Verified to agree (measured)

| Behaviour                              | Result                    |
| -------------------------------------- | ------------------------- |
| `rate` clamps to 0-5                   | `rating=127` stored as 5  |
| `get_art` unknown id answers 404       | HTTP 404, JSON message    |
| Playlist actions on a missing playlist | `4704` not found          |
| `goodbye` ends the session             | later calls answer `4701` |

### Not yet verified

Each of these needs a test against the live server before a verdict is recorded.

- `playlist_edit`: an unknown `owner` is refused, a non-existent song in `items` is refused before any track is
  replaced, and an invalid `type` is refused.
- `playlist_generate`: an unknown `album` or `artist` returns nothing, `album` and `artist` match by id, and `offset`
  applies before `limit`.
- `playlist_remove_song` naming no item, track or clear is refused.
- `bookmark_create` returns the created bookmark; `bookmark_edit` without `client` keeps the stored client.
- `flag` with a future `date` must not pin the favourite to the top of newest lists.
- `stats`: `filter=flagged` for the user asked about, and the real `total_count` for `highest`, `frequent`, `recent`,
  `forgotten`.
- `genre_songs`, `song_tags` and `url_to_song` treat disabled songs like unknown ids (we have no disabled songs, so
  probably not applicable).
- `advanced_search` `other_user` operators 7 to 9 (rated 4, 3 or 2 stars or more) and the `artist` filter of the
  playlists `cond`.
- `get_lyrics`: one failing plugin must not fail the request (we have no plugins).
- Request parameters as a JSON body on POST, PUT, PATCH and DELETE; the `Authorization: Bearer` and `APIKey` headers;
  secrets in the query string deprecated.
- `ping` without `version` leaves the session version alone; `handshake` of a disabled account is refused.
- Browse sorts added in 6.9.3: `playlist` `creation_date`, `album`, `artist` and `podcast` `total_skip`, `artist`
  `last_update`. They depend on `sort` support and on the missing data.

### Not applicable

These entries concern actions in Tier 3 or features we do not have: `users` access filters, `user_edit`,
`user_create`, `lost_password`, `toggle_follow`, `timeline`, `friends_timeline`, `last_shouts`, `democratic`,
`share_edit`, `shares`, `localplay`, `podcast_episode_delete` and `update_podcast` access checks, `catalog_action`
`scan_catalog_folders`, `catalog_file` and `catalog_folder` path confinement, `preference_edit`, the
`api_force_version` preference, the `allow_personal_info_recent` opt-out, garbage collected counts, `random` and
everything marked API8 only.

## Regenerating the findings

The object tables come from the contract record. After closing a gap, remove its lines from
`tests/features/schemas/api6-known-gaps.json` (the scenarios fail until you do). To refresh the record against a
running test server:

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
