<?php

/**
 * Nextcloud Music app
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author Lachlan de Waard <lachlan.00@gmail.com>
 * @copyright Lachlan de Waard 2026
 */

namespace OCA\Music\Tests\Utility;

class Api6SchemaValidatorTest extends \PHPUnit\Framework\TestCase {
	private const SCHEMA_FILE = __DIR__ . '/../../../features/schemas/ampache-api6.schemas.json';

	private function validator() : Api6SchemaValidator {
		return Api6SchemaValidator::fromFile(self::SCHEMA_FILE);
	}

	private function liveStream(array $overrides = []) : array {
		return $overrides + [
			'id'      => '3', 'name' => 'Radio', 'url' => 'http://x/stream', 'codec' => 'mp3',
			'catalog' => '1', 'site_url' => null, 'art' => 'http://x/art', 'has_art' => false
		];
	}

	public function testConformingResponsePasses() {
		$response = ['total_count' => 1, 'md5' => 'abc', 'live_stream' => [$this->liveStream()]];
		$this->assertSame([], $this->validator()->validate($response, 'LiveStreamsResponse'));
	}

	public function testMissingProperties() {
		$stream = $this->liveStream();
		unset($stream['codec'], $stream['catalog']);
		$response = ['live_stream' => [$stream]];

		$this->assertSame([
			"$ missing 'md5'",
			"$ missing 'total_count'",
			"$.live_stream[] missing 'catalog'",
			"$.live_stream[] missing 'codec'",
		], $this->validator()->validate($response, 'LiveStreamsResponse'));
	}

	public function testUndeclaredProperty() {
		$response = ['total_count' => 1, 'md5' => 'abc', 'live_stream' => [$this->liveStream(['preciserating' => 0])]];
		$this->assertSame(
			["$.live_stream[] has undeclared 'preciserating'"],
			$this->validator()->validate($response, 'LiveStreamsResponse')
		);
	}

	public function testScalarTypesAreStrict() {
		// the id must be a string and has_art a boolean, not their numeric look-alikes
		$stream = $this->liveStream(['id' => 3, 'has_art' => 0]);
		$this->assertSame([
			'$.has_art expected boolean, got int',
			'$.id expected string, got int',
		], $this->validator()->validate($stream, 'LiveStreamObject'));
	}

	public function testNullIsOnlyAcceptedWhereNullable() {
		// `site_url` is nullable but `catalog` is not
		$stream = $this->liveStream(['catalog' => null]);
		$this->assertSame(
			['$.catalog is null but the schema does not allow null'],
			$this->validator()->validate($stream, 'LiveStreamObject')
		);
	}

	public function testEqualViolationsOfManyItemsAreReportedOnce() {
		$bad = $this->liveStream(['id' => 1]);
		$response = ['total_count' => 3, 'md5' => 'abc', 'live_stream' => [$bad, $bad, $this->liveStream()]];
		$this->assertSame(
			['$.live_stream[].id expected string, got int'],
			$this->validator()->validate($response, 'LiveStreamsResponse')
		);
	}

	public function testListAndObjectConfusion() {
		$violations = $this->validator()->validate(['live_stream' => $this->liveStream()], 'LiveStreamsResponse');
		$this->assertContains('$.live_stream expected array, got object', $violations);

		$violations = $this->validator()->validate([$this->liveStream()], 'LiveStreamObject');
		$this->assertSame(['$ expected object, got array'], $violations);
	}

	public function testEmptyArrayIsAnEmptyListAndAnEmptyObject() {
		$response = ['total_count' => 0, 'md5' => 'abc', 'live_stream' => []];
		$this->assertSame([], $this->validator()->validate($response, 'LiveStreamsResponse'));

		// the genre `merge` has no declared shape beyond being an array
		$genre = ['id' => '1', 'name' => 'Rock', 'albums' => 1, 'artists' => 1, 'songs' => 1, 'videos' => 0,
			'playlists'   => 0, 'live_streams' => 0, 'is_hidden' => false, 'merge' => []];
		$this->assertSame([], $this->validator()->validate($genre, 'GenreObject'));
	}

	public function testOneOfAlternatives() {
		$validator = new Api6SchemaValidator(['Items' => [
			'oneOf' => [['type' => 'integer'], ['type' => 'array', 'items' => ['type' => 'string']]]
		]]);
		$this->assertSame([], $validator->validate(3, 'Items'));
		$this->assertSame([], $validator->validate(['a', 'b'], 'Items'));
		$this->assertSame(['$ matches 0 of the oneOf alternatives (a string)'], $validator->validate('x', 'Items'));
	}

	public function testNullableNextToARef() {
		$validator = new Api6SchemaValidator([
			'Ref'    => ['type' => 'object', 'properties' => ['id' => ['type' => 'string']], 'required' => ['id']],
			'Holder' => ['type' => 'object', 'properties' => ['ref' => ['$ref' => '#/components/schemas/Ref', 'nullable' => true]]],
		]);
		$this->assertSame([], $validator->validate(['ref' => null], 'Holder'));
		$this->assertSame(["$.ref missing 'id'"], $validator->validate(['ref' => []], 'Holder'));
	}

	public function testAdditionalPropertiesSchema() {
		$validator = new Api6SchemaValidator(['Map' => [
			'type' => 'object', 'additionalProperties' => ['type' => 'integer']
		]]);
		$this->assertSame([], $validator->validate(['a' => 1, 'b' => 2], 'Map'));
		$this->assertSame(['$.b expected integer, got string'], $validator->validate(['a' => 1, 'b' => 'x'], 'Map'));
	}

	public function testUnresolvableReferenceThrows() {
		$validator = new Api6SchemaValidator(['A' => ['$ref' => '#/components/schemas/Missing']]);
		$this->expectException(\InvalidArgumentException::class);
		$validator->validate([], 'A');
	}

	public function testEveryReferenceOfTheVendoredSchemasResolves() {
		$content = \json_decode(\file_get_contents(self::SCHEMA_FILE), true);
		$this->assertCount(23, $content['schemas']);

		\array_walk_recursive($content['schemas'], function ($value, $key) use ($content) {
			if ($key === '$ref') {
				$name = \substr($value, \strlen('#/components/schemas/'));
				$this->assertArrayHasKey($name, $content['schemas'], "Dangling reference $value");
			}
		});
	}
}
