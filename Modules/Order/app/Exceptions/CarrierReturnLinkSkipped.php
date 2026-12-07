<?php

declare(strict_types=1);

namespace Modules\Order\Exceptions;

use RuntimeException;

/** #174: no existing return request is suitable; never create a fallback lifecycle. */
class CarrierReturnLinkSkipped extends RuntimeException {}
