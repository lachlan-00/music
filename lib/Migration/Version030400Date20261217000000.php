<?php

declare(strict_types=1);

/**
 * Nextcloud - Music app
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author Lachlan de Waard <lachlan.00@gmail.com>
 * @copyright Lachlan de Waard 2026
 */

namespace OCA\Music\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add the column `generator` to the podcast channels. It is filled when the channel feed is next refreshed.
 */
class Version030400Date20261217000000 extends SimpleMigrationStep {

	/**
	 * @param IOutput $output
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options
	 * @return null|ISchemaWrapper
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options) {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$channels = $schema->getTable('music_podcast_channels');
		// the migration may be re-run after a partial failure
		if (!$channels->hasColumn('generator')) {
			$channels->addColumn('generator', Types::STRING, ['notnull' => false, 'length' => 256]);
		}

		return $schema;
	}
}
