Feature: Ampache API - Unsupported actions
  In order to know that an action is not available on this server
  As a client
  I need unknown and unsupported actions to be answered like on the original Ampache server

  The original server answers them with "Invalid Request". The code is 405 on API4 and 4705 later, and only
  API6 adds the HTTP status 400.


  Scenario Outline: An unsupported action is rejected on API6 with the HTTP status
    Given I am logged in with API version "6.9.3"
    When I request the "<action>" resource expecting an error
    Then the response status should be "400"
    And the error code should be "4705" of type "system"

    Examples:
      | action       |
      | bogus_action |
      | video        |
      | share_create |
      | smartlists   |
      | song_delete  |


  Scenario: An unsupported action is rejected on API5 without an HTTP status
    Given I am logged in with API version "5.6.0"
    When I request the "video" resource expecting an error
    Then the response status should be "200"
    And the error code should be "4705" of type "system"


  Scenario: An unsupported action is rejected on API4 with the old code
    Given I am logged in with an auth token
    When I request the "video" resource expecting an error
    Then the response status should be "200"
