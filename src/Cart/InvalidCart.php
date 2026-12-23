<?php

namespace HataShop\Cart;

use InvalidArgumentException;

/**
 * Lines no cart can hold: too many, or a quantity out of bounds.
 */
final class InvalidCart extends InvalidArgumentException {}
