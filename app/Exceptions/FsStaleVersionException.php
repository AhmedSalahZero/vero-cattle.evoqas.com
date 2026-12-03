<?php

namespace App\Exceptions;

use RuntimeException;

// A study document was saved from a page that had not seen the latest version
// (someone else, or another browser tab, saved in between). The save is refused
// so nothing typed by the other person is overwritten.
class FsStaleVersionException extends RuntimeException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('This study was changed somewhere else. Reload it before saving.');
    }
}
