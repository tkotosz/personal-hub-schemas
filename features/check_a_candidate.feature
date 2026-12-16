Feature: Check a candidate
  In order to never break a client of the platform's APIs by accident
  As the platform's composition
  I want every candidate checked against the live APIs before it goes live

  Rules:
    - The first candidate of an API passes: there is nothing to break.
    - A candidate that only adds passes. When the composition asks, it is published as the next
      version of the API, naming the services whose subgraph changed and listing its changes.
    - A breaking change (a type, field or enum value removed, a type changed, an argument made
      required) refuses the candidate: nothing is published, and the check is kept.
    - A known operation (an MCP tool, a registered public operation) that the live API answers and
      the candidate would not refuses the candidate too, with the operation named. One the live API
      does not answer either is not the candidate's doing.
    - Breaking changes accepted on purpose are published, marked as accepted.
    - A candidate the same as the live API publishes nothing.
    - A check before a deploy never publishes, even when it passes.
    - An API no service offers any more is a breaking change.
    - An API schema that can't be read is refused before anything is compared, and nothing is kept.

  Scenario: The first candidate passes and becomes version 1
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    Then the check passes
    And version 1 of the admin API is live, changed by media

  Scenario: An addition passes and becomes the next version
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! rating: Int }
      """
    Then the check passes
    And version 2 of the admin API is live, changed by media
    And its changes are:
      | level | message                        |
      | safe  | MediaEntry.rating was added.   |

  Scenario: A removed field is refused and nothing goes live
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! rating: Int }
      """
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    Then the check is refused
    And its changes are:
      | level    | message                          |
      | breaking | MediaEntry.rating was removed.   |
    And version 1 of the admin API is still live
    And the refused check is kept

  Scenario: A tool the candidate would break is named
    Given the live admin API of media is:
      """
      type Query { mediaEntries(kind: String): [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    And the admin tool file "mcp-tools/media.graphql" holds:
      """
      query MediaList @mcpTool(name: "media_list", description: "Lists entries") {
        mediaEntries(kind: "BOOK") { id title }
      }
      """
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries(kinds: [String!]): [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    Then the check is refused
    And the broken operations are:
      | source                  | name      |
      | mcp-tools/media.graphql | MediaList |

  Scenario: A tool that already failed on the live API is not blamed on the candidate
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    And the admin tool file "mcp-tools/media.graphql" holds:
      """
      query MediaList @mcpTool(name: "media_list", description: "Lists entries") {
        mediaEntries { id title rating }
      }
      """
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! year: Int }
      """
    Then the check passes
    And there are no broken operations

  Scenario: Breaking changes accepted on purpose are published, marked as accepted
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! rating: Int }
      """
    When the platform composes the admin API of media, accepting breaking changes:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    Then the check is accepted
    And version 2 of the admin API is live, changed by media
    And it is marked as accepted with breaking changes

  Scenario: A candidate the same as the live API publishes nothing
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    Then the check passes
    And version 1 of the admin API is still live

  Scenario: A check before a deploy never publishes
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    When the deploy of media is checked with its admin API:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! rating: Int }
      """
    Then the check passes
    And version 1 of the admin API is still live

  Scenario: A public API no service offers any more is a breaking change
    Given the live admin API of media is:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    And the live public API of media is:
      """
      type Query { publishedEntries: [String!]! }
      """
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      type MediaEntry { id: ID! title: String! }
      """
    Then the check is refused
    And its changes are:
      | level    | message                                                |
      | breaking | The public API was removed: no service offers it.      |

  Scenario: An API schema that can't be read is refused before anything is compared
    When the platform composes the admin API of media:
      """
      type Query { mediaEntries: [MediaEntry!]! }
      """
    Then the schema can't be read
    And no check is kept
