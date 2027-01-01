<?php

namespace App\Support\Mcp;

use Attribute;

/**
 * Marks an MCP tool a signed-in user may call before verifying their email address. Only the
 * profile tools carry it, because the web profile page opens then too, so a mistyped address can
 * be corrected.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class AllowsUnverifiedEmail {}
