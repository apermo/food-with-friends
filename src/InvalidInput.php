<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use InvalidArgumentException;

/**
 * Signals input that a user has to correct. The message is translated and shown to the user.
 */
final class InvalidInput extends InvalidArgumentException {

	/**
	 * Code for input that was fine for an earlier state of the event, sent as HTTP status so the page updates itself.
	 */
	public const OUTDATED = 409;
}
