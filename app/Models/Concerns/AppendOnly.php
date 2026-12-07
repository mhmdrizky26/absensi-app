<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Log rows are written once. The app refuses to change or delete them.
 *
 * shortcut: guards model calls only, not query builder or direct database
 * access; add database permissions or a hash chain if that must be detected.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(fn () => throw new LogicException('Log tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Log tidak boleh dihapus.'));
    }
}
