Feature: Ampache API - Request validation
  In order to get understandable errors
  As a client
  I need invalid input to be rejected like on the original Ampache server


  Scenario: A flag value which is not a boolean is rejected
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "song"
    And I specify the parameter "id" with value "1"
    And I specify the parameter "flag" with value "maybe"
    And I request the "flag" resource expecting an error
    Then the error code should be "4710" of type "flag"


  Scenario: The type of an object is not case sensitive
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "limit" with value "1"
    And I request the "songs" resource
    And I store the "@id" of the first result as "songId"
    And I specify the parameter "type" with value "Song"
    And I specify the parameter "id" with value ":songId"
    And I specify the parameter "rating" with value "0"
    And I request the "rate" resource
    Then the response should not be an error


  Scenario: A playlist with an unknown type is rejected
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "name" with value "Validation test"
    And I specify the parameter "type" with value "secret"
    And I request the "playlist_create" resource expecting an error
    Then the error code should be "4710" of type "type"


  Scenario: A playlist without a name is rejected
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "name" with value ""
    And I request the "playlist_create" resource expecting an error
    Then the error code should be "4710" of type "system"


  Scenario: A live stream with an invalid home page URL is rejected
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "name" with value "Validation test"
    And I specify the parameter "url" with value "http://invalid.example/stream.mp3"
    And I specify the parameter "site_url" with value "not a url"
    And I request the "live_stream_create" resource expecting an error
    Then the error code should be "4710" of type "site_url"


  Scenario: A search for the album disks gives an empty result
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "album_disk"
    And I request the "search" resource
    Then the response should not be an error


  Scenario: A playlist generated for an unknown album is empty
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "album" with value "99999"
    And I specify the parameter "format" with value "index"
    And I request the "playlist_generate" resource
    Then the response should not be an error


  Scenario: The statistics of another user are refused
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "song"
    And I specify the parameter "filter" with value "random"
    And I specify the parameter "username" with value "someone_else"
    And I request the "stats" resource expecting an error
    Then the error code should be "4703" of type "system"


  Scenario Outline: The songs, albums and artists of an unknown genre are not found
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "filter" with value "99999"
    And I request the "<action>" resource expecting an error
    Then the error code should be "4704" of type "system"

    Examples:
      | action        |
      | genre_songs   |
      | genre_albums  |
      | genre_artists |


  Scenario Outline: Editing or deleting a podcast which does not exist is not found
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "filter" with value "99999"
    And I request the "<action>" resource expecting an error
    Then the error code should be "4704" of type "system"

    Examples:
      | action                 |
      | podcast_edit           |
      | podcast_episode_delete |


  Scenario: The external metadata of an unknown object type is a bad request
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "bogus"
    And I specify the parameter "filter" with value "1"
    And I request the "get_external_metadata" resource expecting an error
    Then the error code should be "4710" of type "type"


  Scenario: The external metadata of an unknown object is not found
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "artist"
    And I specify the parameter "filter" with value "99999"
    And I request the "get_external_metadata" resource expecting an error
    Then the error code should be "4704" of type "system"


  Scenario: The playlist listings include the smart list unless hide_search is set
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "playlist"
    And I request the "list" resource in JSON format
    Then the JSON path "list.0.name" should be "All tracks"


  Scenario: The smart list is left out of the playlist listing with hide_search
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "playlist"
    And I specify the parameter "hide_search" with value "1"
    And I request the "list" resource in JSON format
    Then the JSON path "list" should be an empty list


  Scenario: A scrobble with the MusicBrainz ids of a song which matches by name alone is recorded
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "song" with value "Reverie"
    And I specify the parameter "artist" with value "Simon Bowman"
    And I specify the parameter "album" with value "Orchestral Film Music Vol. 1"
    And I specify the parameter "songmbid" with value "00000000-0000-0000-0000-000000000001"
    And I specify the parameter "artistmbid" with value "00000000-0000-0000-0000-000000000002"
    And I specify the parameter "albummbid" with value "00000000-0000-0000-0000-000000000003"
    And I request the "scrobble" resource
    Then the response should not be an error


  Scenario: An album reports the data derived from its songs
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "filter" with value "Orchestral Film Music Vol. 1"
    And I request the "albums" resource in JSON format
    Then the JSON path "album.0.songartists.0.name" should be "Simon Bowman"
    And the JSON path "album.0.original_year" should be "2013"


  Scenario: Recording the plays of another user is refused
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "filter" with value "1"
    And I specify the parameter "user" with value "someone_else"
    And I request the "record_play" resource expecting an error
    Then the error code should be "4703" of type "system"
