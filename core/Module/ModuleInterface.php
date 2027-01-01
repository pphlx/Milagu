<?php

declare(strict_types=1);

namespace Milagu\Core\Module;

/**
 * Contract v1 interface implemented by every Milagu vertical module.
 */
interface ModuleInterface
{
    public static function fromContext(ModuleContext $context): self;

    public function boot(ModuleContext $context): void;
}
