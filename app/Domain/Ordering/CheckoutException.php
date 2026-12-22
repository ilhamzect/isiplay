<?php

namespace App\Domain\Ordering;

use RuntimeException;

/** A checkout problem the buyer can be told about as-is. */
class CheckoutException extends RuntimeException {}
