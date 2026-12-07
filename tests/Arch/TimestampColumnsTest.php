<?php

// U15-6a — On MySQL/MariaDB with explicit_defaults_for_timestamp = OFF, the FIRST
// `timestamp NOT NULL` column of a table silently gets `DEFAULT current_timestamp() ON
// UPDATE current_timestamp()`: every later UPDATE of the row rewrites it to "now". In Pando
// that overwrote the legal Terms-acceptance date. A timestamp column must therefore be
// nullable or carry an explicit default (useCurrent), never be bare.
// `timestamps()` / `softDeletes()` are nullable and fine.

test('no migration declares a bare NOT NULL timestamp column', function () {
    $bad = [];
    $files = glob(dirname(__DIR__, 2).'/database/migrations/{,tenant/}*.php', GLOB_BRACE);

    foreach ($files as $file) {
        foreach (file($file) as $n => $line) {
            if (preg_match('/->(timestamp|timestampTz|dateTime|dateTimeTz)\(/', $line)
                && ! preg_match('/->(nullable|useCurrent|default)\(/', $line)) {
                $bad[] = basename($file).':'.($n + 1).': '.trim($line);
            }
        }
    }

    expect($files)->not->toBeEmpty()->and($bad)->toBe([]);
});
