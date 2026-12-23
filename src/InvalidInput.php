<?php

declare(strict_types=1);

namespace Apermo\FoodWithFriends;

use InvalidArgumentException;

/**
 * Signals input that a user has to correct. The message is translated and shown to the user.
 */
final class InvalidInput extends InvalidArgumentException {
}
