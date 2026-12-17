Feature: Ampache API - Ping
  In order to check that the server is alive
  As a client
  I need ping to work, also when I do not name any action


  Scenario: A request with an empty action is treated as a ping
    When I request the "" resource
    Then the element "/root/compatible" should be "350001"


  Scenario: A request with an empty action and a valid session is treated as a ping
    Given I am logged in with an auth token
    When I request the "" resource
    Then the element "/root/compatible" should be "350001"
    And the response should not be an error


  Scenario: A ping with a version switches the session to that API version
    Given I am logged in with API version "6.8.0"
    When I specify the parameter "version" with value "5.6.0"
    And I request the "ping" resource
    Then the element "/root/version" should be "5.6.0"
    And the element "/root/api" should be "5.6.0"


  Scenario: A ping with something else than a version leaves the session alone
    Given I am logged in with API version "6.8.0"
    When I specify the parameter "version" with value "abc"
    And I request the "ping" resource
    Then the element "/root/version" should be "6.8.0"
