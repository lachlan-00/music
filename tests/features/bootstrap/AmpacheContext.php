<?php

/**
 * Nextcloud Music app
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author Morris Jobke <hey@morrisjobke.de>
 * @author Pauli Järvinen <pauli.jarvinen@gmail.com>
 * @copyright Morris Jobke 2015
 * @copyright Pauli Järvinen 2026
 */

use Behat\Behat\Context\Context;
use Behat\Behat\Context\SnippetAcceptingContext;
use Behat\Gherkin\Node\TableNode;
use OCA\Music\Tests\Utility\Api6SchemaValidator;

require_once __DIR__ . '/../../php/utility/Api6SchemaValidator.php';

/**
 * Defines application features from the specific context.
 */
class AmpacheContext implements Context, SnippetAcceptingContext {
	private $client;
	/** @var SimpleXMLElement */
	private $xml;
	/** @var string specifies the requested resource */
	private $resource;
	/** @var array options to pass to the Ampache API request */
	private $options = [];

	/** @var array parsed JSON of the latest request made with the JSON format */
	private $json;
	/** @var string */
	private $baseUrl;
	/** @var string */
	private $username;
	/** @var string */
	private $password;

	/** @var array maps resources to the name of the XML element of the response */
	private $resourceToXMLElementMapping = [
		'player'             => 'now_playing',
		'now_playing'        => 'now_playing',
		'artists'            => 'artist',
		'albums'             => 'album',
		'songs'              => 'song',
		'album_songs'        => 'song',
		'artist_albums'      => 'album',
		'artist_songs'       => 'song',
		'catalogs'           => 'catalog',
		'catalog'            => 'catalog',
		'browse'             => 'browse',
		'live_streams'       => 'live_stream',
		'live_stream'        => 'live_stream',
		'live_stream_create' => 'live_stream',
	];

	/** @var array values picked from earlier responses, usable as ":name" in later parameters */
	private $storedValues = [];

	/** @var int HTTP status of the latest request made with the error-tolerating step */
	private $errorStatus = 0;

	/**
	 * Initializes context.
	 *
	 * Every scenario gets its own context instance.
	 * You can also pass arbitrary arguments to the
	 * context constructor through behat.yml.
	 *
	 * @param $baseUrl
	 * @param $username
	 * @param $password
	 */
	public function __construct($baseUrl, $username, $password) {
		$this->baseUrl = $baseUrl;
		$this->username = $username;
		$this->password = $password;
		$this->client = new AmpacheClient($baseUrl, $username, $password);
		$this->storedValues['username'] = $username; // make visible for the test cases
	}

	/**
	 * @Given I am logged in with an auth token
	 */
	public function iAmLoggedInWithAnAuthToken() {
		if (!$this->client->hasAuthToken()) {
			throw new Exception('No auth token available');
		}
	}

	/**
	 * The API version is negotiated on the handshake and bound to the session, so switching it means
	 * logging in again. Without this, all the scenarios run on the oldest supported version.
	 *
	 * @Given I am logged in with API version :version
	 */
	public function iAmLoggedInWithApiVersion($version) {
		$this->client = new AmpacheClient($this->baseUrl, $this->username, $this->password, $version);
		$this->iAmLoggedInWithAnAuthToken();
	}

	/**
	 * @When I specify the parameter :option with value :value
	 */
	public function iSpecifyTheParameterWithValue($option, $value) {
		$this->options[$option] = $this->storedValues[\ltrim($value, ':')] ?? $value;
	}

	/**
	 * Pick a value from the latest XML response so that it can be used as a parameter of a later request,
	 * referred to as ":name". This is what makes create-read-update-delete rounds expressible.
	 *
	 * @Then I store the :key of the first result as :name
	 */
	public function iStoreTheValueOfTheFirstResult($key, $name) {
		$elements = $this->xml->xpath('/root/' . $this->resourceToXMLElementMapping[$this->resource]);
		if (empty($elements)) {
			throw new Exception('No results to store from' . PHP_EOL . $this->xml->asXML());
		}
		$found = $elements[0]->xpath($key);
		if (empty($found)) {
			throw new Exception("No '$key' in the first result" . PHP_EOL . $this->xml->asXML());
		}
		$this->storedValues[$name] = $found[0]->__toString();
	}

	/**
	 * The JSON counterpart of the step "I store the :key of the first result as :name". The value is
	 * addressed with the same dot-separated path as in "the JSON path :path should be :expected".
	 *
	 * @Then I store the JSON path :path as :name
	 */
	public function iStoreTheJsonPathAs($path, $name) {
		$value = $this->jsonValueAt($path);
		if (!\is_scalar($value)) {
			throw new Exception("Expected a scalar at '$path' but got " . \gettype($value) . PHP_EOL . \json_encode($this->json));
		}
		$this->storedValues[$name] = (string)$value;
	}

	/**
	 * @Then the :key of the first result should contain :expected
	 */
	public function theValueOfTheFirstResultShouldContain($key, $expected) {
		$expected = $this->storedValues[\ltrim($expected, ':')] ?? $expected; // the expected value may be a stored value with the syntax ":key"
		$elements = $this->xml->xpath('/root/' . $this->resourceToXMLElementMapping[$this->resource]);
		if (empty($elements)) {
			throw new Exception('No results' . PHP_EOL . $this->xml->asXML());
		}
		$found = $elements[0]->xpath($key);
		if (empty($found)) {
			throw new Exception("No '$key' in the first result" . PHP_EOL . $this->xml->asXML());
		}
		$actualValue = $found[0]->__toString();
		if (\strpos($actualValue, $expected) === false) {
			throw new Exception("'$actualValue' does not contain '$expected'" . PHP_EOL . $this->xml->asXML());
		}
	}

	/**
	 * @When I request the :resource resource
	 */
	public function iRequestTheResource($resource) {
		$this->xml = $this->client->request($resource, $this->options);
		$this->resource = $resource;
	}

	/**
	 * Unlike the plain request step, this one tolerates both an error body and a non-200 HTTP status, so
	 * that the response can be asserted on rather than aborting the scenario.
	 *
	 * @When I request the :resource resource expecting an error
	 */
	public function iRequestTheResourceExpectingAnError($resource) {
		$result = $this->client->requestExpectingError($resource, $this->options);
		$this->errorStatus = $result['status'];
		$this->xml = $result['xml'];
		$this->resource = $resource;
	}

	/**
	 * @Then the response should not be an error
	 */
	public function theResponseShouldNotBeAnError() {
		$errors = $this->xml->xpath('/root/error');
		if (!empty($errors)) {
			throw new Exception('Unexpected error in the response' . PHP_EOL . $this->xml->asXML());
		}
	}

	/**
	 * @Then the response status should be :status
	 */
	public function theResponseStatusShouldBe($status) {
		if ((int)$status !== $this->errorStatus) {
			throw new Exception("Expected HTTP status $status but got {$this->errorStatus}"
								. PHP_EOL . $this->xml->asXML());
		}
	}

	/**
	 * The error code is rendered as an attribute of the `error` element while the rest of the error details
	 * are child elements of it.
	 *
	 * @Then the error code should be :code of type :type
	 */
	public function theErrorCodeShouldBe($code, $type) {
		$errors = $this->xml->xpath('/root/error');
		if (empty($errors)) {
			throw new Exception('No error in the response' . PHP_EOL . $this->xml->asXML());
		}
		$actualCode = (string)($errors[0]->attributes()['errorCode'] ?? '');
		if ($actualCode !== $code) {
			throw new Exception("Expected error code $code but got '$actualCode'" . PHP_EOL . $this->xml->asXML());
		}
		$actualType = (string)($errors[0]->errorType ?? '');
		if ($actualType !== $type) {
			throw new Exception("Expected error type $type but got '$actualType'" . PHP_EOL . $this->xml->asXML());
		}
	}

	/**
	 * @When I request the :resource resource in JSON format
	 */
	public function iRequestTheResourceInJson($resource) {
		$this->json = $this->client->requestJson($resource, $this->options);
		$this->resource = $resource;
	}

	/**
	 * @Then I should get JSON:
	 */
	public function iShouldGetJson(TableNode $table) {
		$key = $this->resourceToXMLElementMapping[$this->resource];
		if (!\array_key_exists($key, $this->json)) {
			// API versions below 5 unwrap the outermost array, so the shape depends on the negotiated version
			throw new Exception("No '$key' in the response: " . \json_encode($this->json));
		}
		$elements = $this->json[$key];

		$expectedIterator = $table->getIterator();
		foreach ($elements as $element) {
			$expectedElement = $expectedIterator->current();
			$expectedIterator->next();

			if ($expectedElement === null) {
				throw new Exception('More results than expected');
			}

			foreach ($expectedElement as $key => $expectedValue) {
				$actualValue = $element[$key];
				// the table always carries strings, so compare loosely to accept ints and bools as well
				if ($actualValue != $expectedValue) {
					throw new Exception(\ucfirst($key) . " does not match - expected: '$expectedValue'"
										. " got: '" . \var_export($actualValue, true) . "'" . PHP_EOL . \json_encode($this->json));
				}
			}
		}

		$expectedCount = \count($table->getHash());
		$actualCount = \count($elements);
		if ($expectedCount !== $actualCount) {
			throw new Exception('Not all elements are in the result set - ' . $actualCount
								. ' does not match the expected ' . $expectedCount . PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * Assert a single value of the XML response, addressed with an absolute XPath. This is what makes the
	 * nested responses testable, as the table-based steps can only describe a flat list of elements.
	 *
	 * @Then the element :xpath should be :expected
	 */
	public function theElementShouldBe($xpath, $expected) {
		$found = $this->xml->xpath($xpath);
		if ($found === false || empty($found)) {
			throw new Exception("Nothing found with the XPath '$xpath'" . PHP_EOL . $this->xml->asXML());
		}
		$actual = $found[0]->__toString();
		if ($actual !== $expected) {
			throw new Exception("Expected '$expected' at '$xpath' but got '$actual'" . PHP_EOL . $this->xml->asXML());
		}
	}

	/**
	 * @Then there should be :count :xpath elements
	 */
	public function thereShouldBeElements($count, $xpath) {
		$found = $this->xml->xpath($xpath);
		$actual = ($found === false) ? 0 : \count($found);
		if ($actual !== (int)$count) {
			throw new Exception("Expected $count elements at '$xpath' but got $actual"
								. PHP_EOL . $this->xml->asXML());
		}
	}

	/**
	 * Assert a single value of the JSON response, addressed with a dot-separated path where the steps are
	 * either object keys or numeric array indices.
	 *
	 * @Then the JSON path :path should be :expected
	 */
	public function theJsonPathShouldBe($path, $expected) {
		$actual = $this->jsonValueAt($path);
		// the feature files always carry strings, so compare loosely to accept ints and bools as well
		if ($actual != $expected) {
			throw new Exception("Expected '$expected' at '$path' but got '"
								. \var_export($actual, true) . "'" . PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * Walk a dot-separated path within the latest JSON response
	 * @return mixed
	 */
	private function jsonValueAt(string $path) {
		$value = $this->json;
		foreach (\explode('.', $path) as $step) {
			if (!\is_array($value) || !\array_key_exists($step, $value)) {
				throw new Exception("Nothing found at the path '$path', stopped at '$step'"
									. PHP_EOL . \json_encode($this->json));
			}
			$value = $value[$step];
		}
		return $value;
	}

	/**
	 * Like the step above but strict about the JSON type, for the properties which the original Ampache
	 * renders as strings even when the value is numeric.
	 *
	 * @Then the JSON path :path should be the string :expected
	 */
	public function theJsonPathShouldBeTheString($path, $expected) {
		$actual = $this->jsonValueAt($path);
		if (!\is_string($actual)) {
			throw new Exception("Expected a string at '$path' but got " . \gettype($actual)
								. ' ' . \var_export($actual, true) . PHP_EOL . \json_encode($this->json));
		}
		if ($actual !== $expected) {
			throw new Exception("Expected '$expected' at '$path' but got '$actual'"
								. PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * Assert the JSON type alone, for the properties whose value depends on the installation.
	 *
	 * @Then the JSON path :path should be a string
	 */
	public function theJsonPathShouldBeAString($path) {
		$actual = $this->jsonValueAt($path);
		if (!\is_string($actual)) {
			throw new Exception("Expected a string at '$path' but got " . \gettype($actual)
								. ' ' . \var_export($actual, true) . PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * Worded so that it cannot also match the generic step below, which would make the match ambiguous.
	 *
	 * @Then the JSON path :path should be an empty list
	 */
	public function theJsonPathShouldBeAnEmptyList($path) {
		$actual = $this->jsonValueAt($path);
		if ($actual !== []) {
			throw new Exception("Expected an empty list at '$path' but got " . \var_export($actual, true) . PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * Worded so that it cannot also match the generic step above, which would make the match ambiguous.
	 *
	 * @Then the JSON path :path should have no value
	 */
	public function theJsonPathShouldBeNull($path) {
		$actual = $this->jsonValueAt($path);
		if ($actual !== null) {
			throw new Exception("Expected null at '$path' but got " . \gettype($actual)
								. ' ' . \var_export($actual, true) . PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * Check the latest JSON response against a schema of the Ampache API6 OpenAPI document, see
	 * `tests/features/schemas/`.
	 *
	 * The gaps we have not closed yet are listed in `api6-known-gaps.json`, keyed by the requested
	 * resource and the schema. The step fails both on a violation which is not listed (a regression or a
	 * newly discovered gap) and on a listed one which no longer occurs (a closed gap, to be removed from
	 * the list), so the list can only shrink as the implementation improves.
	 *
	 * With the environment variable API6_CONTRACT_RECORD=1, the step instead writes the observed violations
	 * to the list and passes. This is how the list is created or refreshed against a live server.
	 *
	 * @Then the JSON response should conform to the API6 schema :schema
	 */
	public function theJsonResponseShouldConformToTheApi6Schema($schema) {
		$schemaDir = __DIR__ . '/../schemas';
		$validator = Api6SchemaValidator::fromFile($schemaDir . '/ampache-api6.schemas.json');
		$observed = $validator->validate($this->json, $schema);

		$knownGapsFile = $schemaDir . '/api6-known-gaps.json';
		$allKnown = \json_decode(\file_get_contents($knownGapsFile), true) ?? [];
		$key = $this->resource . ' ' . $schema;

		if (\getenv('API6_CONTRACT_RECORD') === '1') {
			if (empty($observed)) {
				unset($allKnown[$key]);
			} else {
				$allKnown[$key] = $observed;
			}
			\ksort($allKnown);
			\file_put_contents($knownGapsFile, \json_encode($allKnown, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
			return;
		}

		$known = $allKnown[$key] ?? [];
		$unexpected = \array_diff($observed, $known);
		$closed = \array_diff($known, $observed);

		$problems = [];
		if (!empty($unexpected)) {
			$problems[] = "Violations of the API6 schema $schema which are not known gaps:\n  " . \implode("\n  ", $unexpected);
		}
		if (!empty($closed)) {
			$problems[] = "Known gaps of '$key' which no longer occur, remove them from api6-known-gaps.json:\n  " . \implode("\n  ", $closed);
		}
		if (!empty($problems)) {
			throw new Exception(\implode("\n", $problems) . PHP_EOL . \json_encode($this->json));
		}
	}

	/**
	 * @Then I should get:
	 */
	public function iShouldGet(TableNode $table) {
		$elements = $this->xml->xpath('/root/'
			. $this->resourceToXMLElementMapping[$this->resource]);

		$expectedIterator = $table->getIterator();
		foreach ($elements as $element) {
			$expectedElement = $expectedIterator->current();
			$expectedIterator->next();

			if ($expectedElement === null) {
				throw new Exception('More results than expected');
			}

			foreach ($expectedElement as $key => $expectedValue) {
				$actualValue = (string)($element->xpath($key)[0] ?? '');
				if ($actualValue !== $expectedValue) {
					throw new Exception(\ucfirst($key) . ' does not match - expected: ' . $expectedValue . ' got: ' . $actualValue . PHP_EOL . $this->xml->asXML());
				}
			}
		}

		// getHash() doesn't return the header of the table
		$expectedCount = \count($table->getHash());
		$actualCount = \count($elements);
		if ($expectedCount !== $actualCount) {
			throw new Exception('Not all elements are in the result set - ' . $actualCount . ' does not match the expected ' . $expectedCount . PHP_EOL . $this->xml->asXML());
		}
	}
}
