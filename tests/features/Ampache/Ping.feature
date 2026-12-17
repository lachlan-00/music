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
