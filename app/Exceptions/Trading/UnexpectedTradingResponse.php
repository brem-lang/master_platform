<?php

namespace App\Exceptions\Trading;

use RuntimeException;

/**
 * The trading API answered, but not in a shape that is safe to sync from.
 */
class UnexpectedTradingResponse extends RuntimeException {}
