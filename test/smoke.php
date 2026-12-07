<?php
    /* Libchart - PHP chart library
     * Copyright (C) 2005-2011 Jean-Marc Tremeaux (jm.tremeaux at gmail.com)
     *
     * This program is free software: you can redistribute it and/or modify
     * it under the terms of the GNU General Public License as published by
     * the Free Software Foundation, either version 3 of the License, or
     * (at your option) any later version.
     *
     * This program is distributed in the hope that it will be useful,
     * but WITHOUT ANY WARRANTY; without even the implied warranty of
     * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
     * GNU General Public License for more details.
     *
     * You should have received a copy of the GNU General Public License
     * along with this program.  If not, see <http://www.gnu.org/licenses/>.
     */

    /**
     * Smoke test: render every regression-test case through the library
     * with error_reporting(E_ALL) and treat any warning/deprecation as a
     * failure. A run with zero failures means the library is clean for the
     * running PHP version.
     *
     * Each case runs in its own child PHP process, exactly like separate web
     * requests would (several cases declare identically named classes).
     *
     * Usage:
     *   php test/smoke.php               run all cases, fail on the first issue
     *   php test/smoke.php --collect     report every diagnostic across all cases
     */

    error_reporting(E_ALL);

    // ------------------------------------------------------------------
    // Child mode: render exactly one case.
    // ------------------------------------------------------------------
    if (($pos = array_search('--case', $argv)) !== false) {
        $case = $argv[$pos + 1];
        $collect = in_array('--collect', $argv);
        $diagnostics = array();

        // Cases that are designed to die (they exercise the data-model
        // guards); the die() message is checked below.
        $expectedDie = array('novalue3.php' => 'Error: No dataset defined.');

        set_error_handler(function ($severity, $message, $file, $line) use ($collect, &$diagnostics) {
            $diagnostics[] = trim(preg_replace('/\s+/', ' ', $message)) . " [$file:$line]";
            if ($collect) {
                return true; // suppress and keep rendering, to enumerate all issues
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        // die()/exit() inside a case ends the child with status 0 and would
        // otherwise look like success; classify such terminations here.
        $completed = false;
        register_shutdown_function(function () use (&$completed, $case, $expectedDie) {
            if ($completed) {
                return;
            }
            $buffered = ob_get_contents();
            $buffered = $buffered === false ? '' : trim($buffered);
            $expected = isset($expectedDie[basename($case)]) ? $expectedDie[basename($case)] : null;
            if ($expected !== null && strpos($buffered, $expected) !== false) {
                fwrite(STDERR, "DIED-EXPECTED: $buffered\n");
                return; // this is the case's intended behavior: success
            }
            fwrite(STDERR, 'ERROR: terminated unexpectedly via die()/fatal (output: '
                . ($buffered === '' ? '(none)' : substr($buffered, 0, 120)) . ")\n");
            exit(1);
        });

        // The cases use relative requires ('../common.php'), resolved against
        // the working directory — reproduce the web-server setup.
        chdir(__DIR__ . '/actual');

        ob_start();
        $error = null;
        try {
            include $case;
        } catch (Throwable $e) {
            $error = get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
        }
        $output = ob_get_clean();
        $completed = true;

        foreach ($diagnostics as $diagnostic) {
            fwrite(STDERR, "DIAGNOSTIC: $diagnostic\n");
        }

        // Every case renders a PNG to stdout; check the magic bytes.
        if ($error !== null) {
            fwrite(STDERR, "ERROR: $error\n");
            exit(1);
        }
        if (strlen($output) <= 8 || strncmp($output, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            fwrite(STDERR, "ERROR: did not produce a valid PNG (" . strlen($output) . " bytes of output)\n");
            exit(1);
        }
        exit(0);
    }

    // ------------------------------------------------------------------
    // Parent mode: run every case in a child process and aggregate.
    // ------------------------------------------------------------------
    $collect = in_array('--collect', $argv);
    $files = glob(__DIR__ . '/actual/*.php');
    sort($files);

    $failed = array();
    $diagnostics = array();

    foreach ($files as $file) {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
            . ' --case ' . escapeshellarg(basename($file))
            . ($collect ? ' --collect' : '')
            . ' 2>&1 >/dev/null';

        $before = count($failed);
        exec($command, $output, $status);
        foreach ($output as $line) {
            if (strncmp($line, 'DIED-EXPECTED: ', 15) === 0) {
                // intended behavior of this case; not a failure
            } else if (strncmp($line, 'DIAGNOSTIC: ', 12) === 0) {
                $diagnostics[] = substr($line, 12);
            } else if (strncmp($line, 'ERROR: ', 7) === 0) {
                $failed[] = basename($file) . ': ' . substr($line, 7);
            } else if ($line !== '') {
                $failed[] = basename($file) . ': ' . $line;
            }
        }
        if ($status !== 0 && count($failed) === $before) {
            $failed[] = basename($file) . ': exited with status ' . $status;
        }
    }

    $diagnostics = array_unique($diagnostics);
    sort($diagnostics);
    foreach ($diagnostics as $diagnostic) {
        fwrite(STDERR, "DIAGNOSTIC: $diagnostic\n");
    }

    if (count($failed) > 0) {
        foreach (array_unique($failed) as $failure) {
            fwrite(STDERR, "FAILED: $failure\n");
        }
        fwrite(STDERR, sprintf("\n%d case failures, %d unique diagnostics.\n", count(array_unique($failed)), count($diagnostics)));
        exit(1);
    }

    fwrite(STDERR, sprintf("OK: all %d cases behaved as expected (failures: 0, diagnostics: %d%s).\n",
        count($files), count($diagnostics),
        $collect ? '' : ' — none tolerated in strict mode'));
    exit(0);
