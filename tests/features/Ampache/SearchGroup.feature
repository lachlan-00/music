Feature: Ampache API - Grouped search
  In order to search several kinds of objects at once
  As a client
  I need search_group to return the matches of each type of the group


  Scenario: The music group searches albums, artists and songs
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "music"
    And I specify the parameter "operator" with value "and"
    And I specify the parameter "rule_1" with value "title"
    And I specify the parameter "rule_1_operator" with value "0"
    And I specify the parameter "rule_1_input" with value "a"
    And I request the "search_group" resource in JSON format
    Then the JSON path "search.song.0.title" should be a string
    And the JSON path "search.album.0.name" should be a string
    And the JSON path "search.artist.0.name" should be a string


  Scenario: A group search without a rule is a bad request
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "music"
    And I request the "search_group" resource expecting an error
    Then the error code should be "4710" of type "system"


  Scenario: An unknown group is a bad request
    Given I am logged in with API version "6.9.3"
    When I specify the parameter "type" with value "bogus"
    And I specify the parameter "rule_1" with value "title"
    And I specify the parameter "rule_1_operator" with value "0"
    And I specify the parameter "rule_1_input" with value "a"
    And I request the "search_group" resource expecting an error
    Then the error code should be "4710" of type "type"
