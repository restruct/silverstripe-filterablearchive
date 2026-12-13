<?php

namespace Restruct\SilverStripe\FilterableArchive\Tests\Stub;

use SilverStripe\Core\Extension;
use SilverStripe\Dev\TestOnly;

/**
 * Test-only FilterProp extension that answers every can*() check with a fixed value, to prove that
 * an extension still has the first word (extendedCan()) over the holder-based defaults.
 * The answer is a static so a test can set it without re-applying the extension; null means
 * "no opinion", as in core.
 */
class FAFilterPropVeto extends Extension implements TestOnly
{
    /** @var bool|null */
    public static $answer = null;

    public function canView($member = null, $context = [])
    {
        return static::$answer;
    }

    public function canEdit($member = null, $context = [])
    {
        return static::$answer;
    }

    public function canDelete($member = null, $context = [])
    {
        return static::$answer;
    }

    public function canCreate($member = null, $context = [])
    {
        return static::$answer;
    }
}
