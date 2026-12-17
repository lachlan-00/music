@api6-contract
Feature: Ampache API 6 - Response contract
  In order to rely on the same response shapes as with the original Ampache server
  As an Ampache API6 client
  I need the objects returned by the server to match the schemas of the Ampache API6 OpenAPI document

  The schemas are in tests/features/schemas/ampache-api6.schemas.json. The gaps which are still open are
  recorded in tests/features/schemas/api6-known-gaps.json, and the scenarios fail if the output deviates
  from the record in either direction, i.e. if a gap opens or if one gets closed without updating the record.
  The record is refreshed by running the scenarios with the environment variable API6_CONTRACT_RECORD=1.

  These scenarios carry a tag which excludes them from the default Behat run until the record has been
  created against a live server; run them with `composer run-script behat-api6-contract`.


  Scenario: Songs
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "limit" with value "3"
    And I request the "songs" resource in JSON format
    Then the JSON response should conform to the API6 schema "SongsResponse"
    And I store the JSON path "song.0.id" as "songId"
    And I specify the parameter "filter" with value ":songId"
    And I request the "song" resource in JSON format
    And the JSON response should conform to the API6 schema "SongObject"


  Scenario: Albums
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "limit" with value "3"
    And I request the "albums" resource in JSON format
    Then the JSON response should conform to the API6 schema "AlbumsResponse"
    And I store the JSON path "album.0.id" as "albumId"
    And I specify the parameter "filter" with value ":albumId"
    And I request the "album" resource in JSON format
    And the JSON response should conform to the API6 schema "AlbumObject"


  Scenario: Artists
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "limit" with value "3"
    And I request the "artists" resource in JSON format
    Then the JSON response should conform to the API6 schema "ArtistsResponse"
    And I store the JSON path "artist.0.id" as "artistId"
    And I specify the parameter "filter" with value ":artistId"
    And I request the "artist" resource in JSON format
    And the JSON response should conform to the API6 schema "ArtistObject"


  Scenario: Genres
    Given I am logged in with API version "6.9.3"
    When I request the "genres" resource in JSON format
    Then the JSON response should conform to the API6 schema "GenresResponse"


  Scenario: Record labels
    Given I am logged in with API version "6.9.3"
    When I request the "labels" resource in JSON format
    Then the JSON response should conform to the API6 schema "LabelsResponse"


  Scenario: Podcasts
    Given I am logged in with API version "6.9.3"
    When I request the "podcasts" resource in JSON format
    Then the JSON response should conform to the API6 schema "PodcastsResponse"


  Scenario: Live streams
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "name" with value "Behat Contract Radio"
    And I specify the parameter "url" with value "https://cdn.jsdelivr.net/gh/lunu-bounir/audio-equalizer/test/both.ogg"
    And I request the "live_stream_create" resource in JSON format
    Then the JSON response should conform to the API6 schema "LiveStreamObject"
    And I store the JSON path "id" as "stationId"
    And I specify the parameter "filter" with value "Behat Contract Radio"
    And I request the "live_streams" resource in JSON format
    And the JSON response should conform to the API6 schema "LiveStreamsResponse"
    And I specify the parameter "filter" with value ":stationId"
    And I request the "live_stream_delete" resource


  Scenario: Playlists
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "name" with value "Behat Contract Playlist"
    And I request the "playlist_create" resource in JSON format
    Then the JSON response should conform to the API6 schema "PlaylistObject"
    And I store the JSON path "id" as "playlistId"
    And I specify the parameter "filter" with value "Behat Contract Playlist"
    And I request the "playlists" resource in JSON format
    And the JSON response should conform to the API6 schema "PlaylistsResponse"
    And I specify the parameter "filter" with value ":playlistId"
    And I request the "playlist_delete" resource
