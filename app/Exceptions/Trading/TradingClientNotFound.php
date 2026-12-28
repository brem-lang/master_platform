<?php

namespace App\Exceptions\Trading;

use RuntimeException;

/**
 * The trading platform reports that this client no longer exists.
 */
class TradingClientNotFound extends RuntimeException {}
