Feature: Ampache API - Sorting and conditions on the related and compact lists
  In order to order and narrow the lists of an album, an artist or the compact lists
  As a client
  I need the arguments sort and cond to work also on these actions


  Scenario: The songs of an album are sorted by name in descending order
    Given I am logged in with an auth token
    When I specify the parameter "filter" with value "Nuance"
    And I request the "albums" resource
    And I store the "@id" of the first result as "albumId"
    And I specify the parameter "filter" with value ":albumId"
    And I specify the parameter "sort" with value "name,DESC"
    And I request the "album_songs" resource
    Then I should get:
      | title   |
      | Vagues  |
      | Médiane |
      | Aç      |


  Scenario: The songs of an album are sorted by name in ascending order
    Given I am logged in with an auth token
    When I specify the parameter "filter" with value "Nuance"
    And I request the "albums" resource
    And I store the "@id" of the first result as "albumId"
    And I specify the parameter "filter" with value ":albumId"
    And I specify the parameter "sort" with value "name"
    And I request the "album_songs" resource
    Then I should get:
      | title   |
      | Aç      |
      | Médiane |
      | Vagues  |


  Scenario: The sorted songs of an album are paged after the sorting
    Given I am logged in with an auth token
    When I specify the parameter "filter" with value "Nuance"
    And I request the "albums" resource
    And I store the "@id" of the first result as "albumId"
    And I specify the parameter "filter" with value ":albumId"
    And I specify the parameter "sort" with value "name,DESC"
    And I specify the parameter "limit" with value "1"
    And I specify the parameter "offset" with value "1"
    And I request the "album_songs" resource
    Then I should get:
      | title   |
      | Médiane |


  Scenario: The songs of an album are narrowed with the argument cond
    Given I am logged in with an auth token
    When I specify the parameter "filter" with value "Nuance"
    And I request the "albums" resource
    And I store the "@id" of the first result as "albumId"
    And I specify the parameter "filter" with value ":albumId"
    And I specify the parameter "cond" with value "exact_match,vagues"
    And I request the "album_songs" resource
    Then I should get:
      | title  |
      | Vagues |


  Scenario: The list action sorts by name in descending order
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "album"
    And I specify the parameter "sort" with value "name,DESC"
    And I request the "list" resource in JSON format
    Then the JSON path "list.0.name" should be "The Butcher's Ballroom"


  Scenario: The list action is narrowed with the argument cond
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "artist"
    And I specify the parameter "cond" with value "exact_match,simon bowman"
    And I request the "list" resource in JSON format
    Then the JSON path "list.0.name" should be "Simon Bowman"


  Scenario: The browse action sorts the children in descending order
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "catalog"
    And I specify the parameter "filter" with value "music"
    And I specify the parameter "sort" with value "name,DESC"
    And I request the "browse" resource in JSON format
    Then the JSON path "browse.0.name" should be "Simon Bowman"
