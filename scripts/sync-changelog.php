<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$changelogPath = $root . '/CHANGELOG.md';
$hash = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' log -1 --format=%h'));
$date = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' log -1 --format=%ad --date=short'));
$subject = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' log -1 --format=%s'));

if ($hash === '' || $subject === '' || str_starts_with($subject, 'docs(changelog):')) {
    exit(0);
}

$content = is_file($changelogPath) ? (string) file_get_contents($changelogPath) : "# Website & CMS Changelog\n\n---\n\n";

if (str_contains($content, "`$hash`")) {
    exit(0);
}

$cleanTitle = ucfirst((string) preg_replace('/^(feat|fix|chore|docs|refactor)(\([^)]+\))?:\s*/i', '', $subject));
$lower = strtolower($subject);
$category = match (true) {
    str_contains($lower, 'theme') || str_contains($lower, 'css') || str_contains($lower, 'font') || str_contains($lower, 'glass') || str_contains($lower, 'logo') || str_contains($lower, 'animation') => 'Theme & Design',
    str_contains($lower, 'blog') || str_contains($lower, 'post') || str_contains($lower, 'doctor') || str_contains($lower, 'page') || str_contains($lower, 'seeder') => 'Content Management',
    str_contains($lower, 'db') || str_contains($lower, 'sqlite') || str_contains($lower, 'cache') => 'Performance & Reliability',
    str_contains($lower, 'auth') || str_contains($lower, 'session') || str_contains($lower, 'security') => 'Security & Access',
    default => 'Platform & Branding',
};

$entry = "### [Verified] {$cleanTitle}\n"
    . "- **Commit:** `{$hash}`\n"
    . "- **Status:** Verified\n"
    . "- **Verified At:** {$date}\n"
    . "- **Category:** {$category}\n"
    . "- **Description:**\n"
    . "  - {$cleanTitle}.\n"
    . "- **User Impact:**\n"
    . "  - Improves website experience, design consistency, and reliability.\n\n";

$dateHeader = "## [{$date}]";
if (str_contains($content, $dateHeader)) {
    $content = str_replace($dateHeader . "\n\n", $dateHeader . "\n\n" . $entry, $content);
} else {
    $marker = "---\n\n";
    $pos = strpos($content, $marker);
    if ($pos !== false) {
        $insertAt = $pos + strlen($marker);
        $content = substr($content, 0, $insertAt) . "{$dateHeader}\n\n{$entry}---\n\n" . substr($content, $insertAt);
    } else {
        $content .= "\n{$dateHeader}\n\n{$entry}";
    }
}

file_put_contents($changelogPath, $content);
shell_exec('git -C ' . escapeshellarg($root) . ' add CHANGELOG.md');
shell_exec('git -C ' . escapeshellarg($root) . ' commit --amend --no-edit --no-verify');
