<?php declare(strict_types=1);

/**
 * Nextcloud Music app
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author Morris Jobke <hey@morrisjobke.de>
 * @copyright Morris Jobke 2013
 */

namespace OCA\Music\Middleware;

class AmpacheException extends \Exception {
	private string $errorType;

	/**
	 * @param string $errorType 'system' for the problems the user can't change, otherwise the name of the faulty request parameter
	 */
	public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null, string $errorType = 'system') {
		parent::__construct($message, $code, $previous);
		$this->errorType = $errorType;
	}

	public function getErrorType() : string {
		return $this->errorType;
	}
}
