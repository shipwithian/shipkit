<?php

namespace Tests\Fixtures\Mcp;

use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * A second consequential tool, to prove a token for one tool never confirms another.
 */
#[Name('cancel_test_order')]
#[IsDestructive]
class CancelTestOrderTool extends PlaceTestOrderTool {}
