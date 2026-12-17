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

/**
 * Validates decoded JSON against the object schemas of the Ampache API6 OpenAPI document
 * (`tests/features/schemas/ampache-api6.schemas.json`).
 *
 * This implements only the subset of JSON Schema / OpenAPI 3.0 which that document uses: `$ref`,
 * `type`, `nullable`, `properties`, `required`, `additionalProperties`, `items` and `oneOf`. The check
 * is strict about the JSON type, because the difference between `"1"` and `1` is exactly the kind
 * of drift a client notices.
 *
 * The result is a list of violation strings, each carrying a normalized path where all array indices
 * are written as `[]`, e.g. `$.song[] missing 'catalog'`. Equal violations on different array items
 * are reported once, which keeps the lists short and stable enough to be recorded as known gaps.
 */
class Api6SchemaValidator {
	private const REF_PREFIX = '#/components/schemas/';

	/** @var array<string, array> */
	private array $schemas;

	/**
	 * @param array<string, array> $schemas The schemas by name, as in `components.schemas`
	 */
	public function __construct(array $schemas) {
		$this->schemas = $schemas;
	}

	public static function fromFile(string $path) : self {
		$content = \json_decode(\file_get_contents($path), true);
		if (!\is_array($content) || !isset($content['schemas'])) {
			throw new \InvalidArgumentException("The file $path does not contain a 'schemas' map");
		}
		return new self($content['schemas']);
	}

	/**
	 * @param mixed $data The decoded JSON (with `json_decode(..., true)`)
	 * @return string[] Sorted unique violations; empty if the data conforms to the schema
	 */
	public function validate($data, string $schemaName) : array {
		$violations = [];
		$this->check($data, ['$ref' => self::REF_PREFIX . $schemaName], '$', $violations);
		$violations = \array_values(\array_unique($violations));
		\sort($violations);
		return $violations;
	}

	/**
	 * @param mixed $data
	 * @param string[] $violations
	 */
	private function check($data, array $schema, string $path, array &$violations) : void {
		$schema = $this->resolve($schema);

		if ($data === null) {
			if (empty($schema['nullable'])) {
				$violations[] = "$path is null but the schema does not allow null";
			}
			return;
		}

		if (isset($schema['oneOf'])) {
			$matching = 0;
			foreach ($schema['oneOf'] as $alternative) {
				$alternativeViolations = [];
				$this->check($data, $alternative, $path, $alternativeViolations);
				if (empty($alternativeViolations)) {
					$matching++;
				}
			}
			if ($matching !== 1) {
				$violations[] = "$path matches $matching of the oneOf alternatives (a " . self::describeType($data) . ')';
			}
			return;
		}

		switch ($schema['type'] ?? null) {
			case 'object':
				$this->checkObject($data, $schema, $path, $violations);
				break;
			case 'array':
				$this->checkArray($data, $schema, $path, $violations);
				break;
			case 'string':
			case 'integer':
			case 'number':
			case 'boolean':
				if (!self::isOfScalarType($data, $schema['type'])) {
					$violations[] = "$path expected {$schema['type']}, got " . self::describeType($data);
				}
				break;
			default:
				// no type constraint
				break;
		}
	}

	/**
	 * @param mixed $data
	 * @param string[] $violations
	 */
	private function checkObject($data, array $schema, string $path, array &$violations) : void {
		// an empty JSON object and an empty JSON array both decode into the empty PHP array
		if (!\is_array($data) || (!empty($data) && self::isList($data))) {
			$violations[] = "$path expected object, got " . self::describeType($data);
			return;
		}

		$properties = $schema['properties'] ?? [];
		foreach ($schema['required'] ?? [] as $name) {
			if (!\array_key_exists($name, $data)) {
				$violations[] = "$path missing '$name'";
			}
		}

		foreach ($data as $name => $value) {
			$name = (string)$name;
			if (isset($properties[$name])) {
				$this->check($value, $properties[$name], "$path.$name", $violations);
			} else {
				$additional = $schema['additionalProperties'] ?? true;
				if ($additional === false) {
					$violations[] = "$path has undeclared '$name'";
				} elseif (\is_array($additional)) {
					$this->check($value, $additional, "$path.$name", $violations);
				}
			}
		}
	}

	/**
	 * @param mixed $data
	 * @param string[] $violations
	 */
	private function checkArray($data, array $schema, string $path, array &$violations) : void {
		if (!\is_array($data) || (!empty($data) && !self::isList($data))) {
			$violations[] = "$path expected array, got " . self::describeType($data);
			return;
		}
		if (isset($schema['items'])) {
			foreach ($data as $item) {
				$this->check($item, $schema['items'], $path . '[]', $violations);
			}
		}
	}

	/**
	 * Follow a `$ref` to the named schema. A `nullable` given beside the `$ref` is kept.
	 */
	private function resolve(array $schema) : array {
		if (!isset($schema['$ref'])) {
			return $schema;
		}

		$ref = $schema['$ref'];
		$name = (\strpos($ref, self::REF_PREFIX) === 0) ? \substr($ref, \strlen(self::REF_PREFIX)) : null;
		if ($name === null || !isset($this->schemas[$name])) {
			throw new \InvalidArgumentException("Unresolvable schema reference '$ref'");
		}

		$resolved = $this->resolve($this->schemas[$name]);
		if (!empty($schema['nullable'])) {
			$resolved['nullable'] = true;
		}
		return $resolved;
	}

	/**
	 * @param mixed $data
	 */
	private static function isOfScalarType($data, string $type) : bool {
		switch ($type) {
			case 'string':
				return \is_string($data);
			case 'integer':
				return \is_int($data);
			case 'number':
				return \is_int($data) || \is_float($data);
			case 'boolean':
				return \is_bool($data);
		}
		return false;
	}

	/**
	 * PHP 8.0 compatible `array_is_list`
	 */
	private static function isList(array $array) : bool {
		return $array === [] || \array_keys($array) === \range(0, \count($array) - 1);
	}

	/**
	 * @param mixed $data
	 */
	private static function describeType($data) : string {
		if (\is_array($data)) {
			return empty($data) || self::isList($data) ? 'array' : 'object';
		}
		return \get_debug_type($data);
	}
}
