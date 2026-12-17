# Subsonic API - gap analysis

Where the Music app's Subsonic implementation (`SubsonicController`) stands against the OpenSubsonic API 1.16.1
specification, and which of the gaps are worth closing. It was measured on 2026-12-17 against the Docker test server
(`tests/start-test-server-docker.sh`), and is written in the style of the Ampache API6 gap analysis.

## Reference and method

The reference is `docs/openapi-opensubsonic.json` of the Ampache `develop` tree (OpenSubsonic API 1.16.1, 87 paths,
sha256 `1eec3a88c956963c...`), together with `docs/subsonic-rest-api-1.16.1.xsd.xml` for the pure Subsonic XML and
`docs/API-subsonic.md`. The tree is consulted read-only. Every claim below was measured, not read off the code:

- The action list is the set of paths of the specification against our `#[SubsonicAPI]` methods.
- The parameters of each action are the query parameters of the specification against the signature of our method.
- The responses of 39 actions were fetched as JSON and validated against their success schema (types, required
  properties, enums and the date-time format); the same calls as XML were validated against the XSD.
- The test library is small, so a property which is emitted only when the data exists is reported as conditional, not
  as missing. A property which appears nowhere in `lib/` is reported as never emitted.

## Summary

|                                               | Count |
| --------------------------------------------- | ----- |
| Endpoints of the specification                | 87    |
| Implemented here                              | 64    |
| Missing                                       | 23    |
| Served here but not part of the specification | 1     |
| Responses validated                           | 39    |
| Responses with a schema violation             | 19    |

We serve `getSongList` as a proprietary extension (`songListsNCM`). The specification lists a `GET` and a `POST` form
of most endpoints; we answer both on every action (the extension `formPost`).

## Missing actions

Every missing action answers the error `0` ("Requested action ... is not supported") with HTTP 200.

- Playback reporting and podcasts: `reportPlayback`, `deletePodcastEpisode`, `downloadPodcastEpisode`
- Transcoding extension: `getTranscodeDecision`, `getTranscodeStream`, `hls.m3u8`
- Legacy: `search`
- Sharing (Nextcloud has its own share dialog): `getShares`, `createShare`, `updateShare`, `deleteShare`
- User and library administration (done with Nextcloud): `createUser`, `updateUser`, `deleteUser`, `changePassword`,
  `startScan`
- No equivalent in this app: `getSonicSimilarTracks`, `findSonicPath`, `jukeboxControl`, `addChatMessage`,
  `getChatMessages`, `getVideoInfo`, `getCaptions`

The ones worth doing are `reportPlayback` (it also fills the `positionMs`, `playbackRate` and `state` properties of
`getNowPlaying`, which the specification ties to the extension `playbackReport`), `deletePodcastEpisode` and
`downloadPodcastEpisode` (the podcast support exists, and the Ampache API gained `podcast_episode_delete`), and the
transcoding pair, because the app already has `AudioTranscodeService`. `search` is deprecated in the specification in
favour of `search2` and `search3`. The sharing and administration actions follow the decision taken for the Ampache
API: Nextcloud handles them. Our extension list names `apiKeyAuthentication`, `formPost`, `getPodcastEpisode`,
`songLyrics`, `indexBasedQueue`, `topSongsByArtistId` and `songListsNCM`; none of the others can be claimed.

## Parameters

The parameters of the 64 implemented actions agree with the specification, except for these optional ones, which are
accepted and ignored:

`musicFolderId` is ignored by `getAlbumList`, `getAlbumList2`, `getArtists`, `getIndexes`, `getRandomSongs`,
`getSongsByGenre`, `getStarred`, `getStarred2`, `search2` and `search3`.

| Action                            | Ignored parameter                                          | Effect                                       |
| --------------------------------- | ---------------------------------------------------------- | -------------------------------------------- |
| 10 list and search actions        | `musicFolderId`                                            | we have a single music folder                |
| `getIndexes`                      | `ifModifiedSince`                                          | the whole index is always returned           |
| `getArtistInfo`, `getArtistInfo2` | `count`                                                    | the number of similar artists is not limited |
| `getLyricsBySongId`               | `enhanced`                                                 | the answer is the same                       |
| `getPlaylists`                    | `username`                                                 | only the playlists of the caller             |
| `updatePlaylist`                  | `public`                                                   | playlists cannot be made public              |
| `stream`                          | `timeOffset`, `size`, `estimateContentLength`, `converted` | the file is streamed from the start          |

## Response objects

### Schema violations (measured)

| Violation                                                                     | Actions                    |
| ----------------------------------------------------------------------------- | -------------------------- |
| `played` is `""` instead of a date-time                                       | 16 actions                 |
| `indexes missing required 'lastModified'`                                     | `getIndexes`               |
| `internetRadioStations.internetRadioStation[].id is integer, expected string` | `getInternetRadioStations` |
| `lyrics missing required 'value'`                                             | `getLyrics`                |

The `played` string affects every action which returns songs (`getAlbum`, `getBookmarks`, `getMusicDirectory`,
`getNowPlaying`, `getPlayQueue`, `getPlayQueueByIndex`, `getPlaylist`, `getRandomSongs`, `getSimilarSongs`,
`getSimilarSongs2`, `getSong`, `getSongsByGenre`, `getStarred`, `getStarred2`, `search2`, `search3`). It is the only
problem of the song, album and playlist objects. The other three are single properties: `getIndexes` lacks the
required `lastModified`, `getInternetRadioStations` gives the station `id` as a number where every other id is a
prefixed string, and `getLyrics` without a match answers an empty `lyrics` object where `value` is required.

### Properties never emitted

These properties of the specification appear nowhere in `lib/`. Most have no data behind them in this app's schema.

| Object                          | Properties                                                                                    | Data available?                      |
| ------------------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------ |
| Child, AlbumID3 songs           | `albumArtists`, `displayAlbumArtist`, `explicitStatus`, `groupings`, `moods`                  | not stored                           |
| Child, AlbumID3 songs           | `movements`, `works`, `bookmarkPosition`                                                      | not stored                           |
| Child, AlbumID3 songs           | `bitDepth`, `channelCount`                                                                    | not stored, getID3 could supply them |
| Child                           | `originalWidth`, `originalHeight`                                                             | video only                           |
| Child                           | `transcodedContentType`, `transcodedSuffix`                                                   | transcoding extension                |
| Child (`getNowPlaying`)         | `positionMs`, `playbackRate`                                                                  | needs `reportPlayback`               |
| AlbumID3                        | `discTitles`, `releaseDate`, `originalReleaseDate`, `releaseTypes`, `explicitStatus`, `moods` | only the year is stored              |
| Artist                          | `disambiguation`                                                                              | not stored                           |
| Contributor                     | `subRole`                                                                                     | not stored                           |
| Playlist                        | `allowedUser`, `readonly`, `validUntil`                                                       | not applicable                       |
| User                            | `avatarLastChanged`, `maxBitRate`                                                             | not applicable                       |
| License                         | `licenseExpires`, `trialExpires`                                                              | not applicable                       |
| Indexes                         | `lastModified`, `shortcut`                                                                    | `lastModified` is required           |
| `getArtistInfo`, `getAlbumInfo` | `smallImageUrl`, `mediumImageUrl`                                                             | only the large image is built        |

The properties `displayArtist`, `artists`, `genres`, `isrc`, `bpm`, `musicBrainzId`, `coverArt`, `starred`,
`userRating` and `averageRating` are emitted only when the data exists, which is why they are absent in the measured
responses. Whether each one is emitted whenever the data exists was not measured on a larger library.

### Properties which the specification does not have

These are emitted as OpenSubsonic additions of the app or are older Subsonic habits, and are harmless for JSON
clients: `mediaType` on artists, `albumCount`, `roles` and `sortName` on the artist entries of `getIndexes` and
`search2`. In the XML, which is validated against the 1.16.1 XSD of pure Subsonic, every error except two is an
OpenSubsonic addition (658 errors in 37 responses; for instance `samplingRate`, `mediaType`, `comment`, `played`,
`sortName`, `displayComposer`, `bpm`, `isCompilation` and the `serverVersion`, `type` and `openSubsonic` attributes of
the root). The two others are the missing `lastModified` of `getIndexes` and the `current` of `getPlayQueue`, which is
an `xs:int` in the XSD but a prefixed string id here and in the OpenSubsonic specification.

## Protocol

| Behaviour                                               | Result                     | Specification                                       |
| ------------------------------------------------------- | -------------------------- | --------------------------------------------------- |
| Wrong password                                          | error `40`                 | agrees                                              |
| `apiKey` together with `u`                              | error `43`                 | agrees                                              |
| Wrong `apiKey`                                          | error `44`                 | agrees                                              |
| Missing required parameter                              | error `10`                 | agrees                                              |
| Unknown id                                              | error `70`                 | agrees                                              |
| Unknown action                                          | error `0`                  | the original server also uses `0`                   |
| Client `v` newer than 1.16.1, or `v` missing            | accepted                   | the original server answers `30` for a newer client |
| HTTP status of an error                                 | 200                        | agrees                                              |
| `f=json`, `f=jsonp`, `f=xml`, `.view` suffix, form POST | all work                   | agrees                                              |
| Range request on `stream`                               | `206` with `Content-Range` | agrees                                              |

`getAlbumList2` supports all the types of the specification (random, newest, highest, frequent, recent, starred,
alphabeticalByName, alphabeticalByArtist, byYear and byGenre); an unknown type answers the error `0`.

## Verified to agree

No violation was found in the JSON of 20 actions: `getAlbumInfo`, `getAlbumInfo2`, `getAlbumList`, `getAlbumList2`,
`getArtist`, `getArtistInfo`, `getArtistInfo2`, `getArtists`, `getGenres`, `getLicense`, `getLyricsBySongId`,
`getMusicFolders`, `getNewestPodcasts`, `getOpenSubsonicExtensions`, `getPlaylists`, `getPodcasts`, `getScanStatus`,
`getUser`, `getVideos`, `tokenInfo`. These checks cover the types and the required properties of the objects they
return, in the test library. Objects which the library does not contain (podcasts, for example) were validated only as
empty lists.

## To do

The Ampache API has priority, so none of this is scheduled. The schema violations come first, as they are small:

|     | Violation to fix                            | Where                                                                              | Fix                                                                                   |
| --- | ------------------------------------------- | ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| 1   | `played` is `""` for a song never played    | `Track::toSubsonicApi` and the album, bookmark and play queue objects (16 actions) | omit the property; check the clients first, as the empty string is written on purpose |
| 2   | `indexes` lacks the required `lastModified` | `getIndexes`                                                                       | add it, and honour `ifModifiedSince`                                                  |
| 3   | radio station `id` is a number              | `getInternetRadioStations`                                                         | give the id as a string like the others                                               |
| 4   | `lyrics` lacks the required `value`         | `getLyrics` without a match                                                        | answer an empty `value`                                                               |

After the violations:

- Answer the error `30` to a client which asks for a newer version than 1.16.1, like the original server.
- Implement `reportPlayback`, `deletePodcastEpisode` and `downloadPodcastEpisode`, and decide about the transcoding
  pair.
- Write a contract test like `Api6Contract.feature` for the JSON of the actions above, with a known-gaps record. The
  scripts used for this document live outside the repository.
