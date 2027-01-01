<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use RuntimeException;

/** A `funnel` block of config/cms.json that cannot be used; the message names the problem for the operator. */
final class FunnelTemplateException extends RuntimeException {}
