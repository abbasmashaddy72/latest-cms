<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Support\IssueDisplay;
use Tests\TestCase;

class IssueDisplayTest extends TestCase
{
    public function test_incident_kind_labels_and_module_names_are_human_readable(): void
    {
        self::assertSame('Application log', IssueDisplay::kind('log'));
        self::assertSame('Unhandled exception', IssueDisplay::kind('exception'));
        self::assertSame('Permission failure', IssueDisplay::kind('permissions'));
        self::assertSame('Identity & Access Management', IssueDisplay::module('iam'));
        self::assertSame('Application', IssueDisplay::module('application'));
        self::assertSame('Motor Insurance', IssueDisplay::module('inmotor'));
        self::assertSame('Custom Diagnostics', IssueDisplay::kind('custom_diagnostics'));
        self::assertSame('gray', IssueDisplay::kindColor('unrecognised_code'));
    }

    public function test_filter_options_preserve_original_codes(): void
    {
        $options = IssueDisplay::kindsFrom(['permissions', 'log', 'exception', 'log']);

        self::assertCount(3, $options);
        self::assertSame('Permission failure', $options['permissions']);
        self::assertSame('Application log', $options['log']);
    }
}
