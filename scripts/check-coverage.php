<?php
// Usage: php scripts/check-coverage.php <clover.xml> <minimum line %>
// Fails when PHPUnit's line coverage of app/ falls below the minimum.
[$self, $file, $minimum] = $argv + [null, null, null];
if (!$file || !is_numeric($minimum) || !is_file($file)) {
    fwrite(STDERR, "Usage: php $self <clover.xml> <minimum line %>\n");
    exit(2);
}
$metrics = simplexml_load_file($file)?->project?->metrics;
$statements = (int) ($metrics['statements'] ?? 0);
if ($statements === 0) {
    fwrite(STDERR, "No statements in $file: was coverage collected?\n");
    exit(2);
}
$percent = 100 * (int) $metrics['coveredstatements'] / $statements;
printf("Laravel line coverage: %.2f%% (minimum %s%%)\n", $percent, $minimum);
exit($percent + 1e-9 >= (float) $minimum ? 0 : 1);
