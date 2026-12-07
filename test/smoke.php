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

        set_error_handler(function ($severity, $message, $file, $line) use ($collect, &$diagnostics) {
            $diagnostics[] = trim(preg_replace('/\s+/', ' ', $message)) . " [$file:$line]";
            if ($collect) {
                return true; // suppress and keep rendering, to enumerate all issues
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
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
            if (strncmp($line, 'DIAGNOSTIC: ', 12) === 0) {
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

    fwrite(STDERR, sprintf("OK: all %d cases rendered a valid PNG with no diagnostics.\n", count($files)));
    exit(0);
