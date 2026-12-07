PHP 8.6-compatible fork
=======================

This is a fork of the discontinued [naku/libchart](https://github.com/naku/libchart)
library, brought up to date so it runs cleanly on modern PHP (tested on 8.5/8.6,
strictly: zero warnings/deprecations). The public API is unchanged: it stays a
drop-in replacement (same classes, same `require`-by-path usage) for projects
still drawing their charts with libchart.

Summary of changes on this fork:

* PHP 7: fixed the parse error in `PieChart::sortPie()` (unparenthesized nested
  ternary) and its fatal static-method `usort()` callback.
* PHP 7: `Bound::computeBound()` counted the dataset object instead of its
  point list (`count()` on objects became fatal).
* PHP 7: all PHP 4 style constructors replaced with `__construct()`.
* PHP 8.0: `printLogo()` no longer calls `imageCreateFromPNG(null)` (the
  resulting `ValueError` is not suppressible with `@`); an empty dataset list
  no longer divides by zero.
* PHP 8.1: computed float coordinates are explicitly `(int)`-cast at every GD
  call (reproducing PHP 5's implicit truncation, so pixels are unchanged).
* PHP 8.2: dynamic properties declared explicitly (`Text`, `Plot`, `PieChart`,
  `Axis`).
* PHP 8.5: `imagefilledpolygon()`'s deprecated point-count argument removed.

Run the regression suite: `php test/smoke.php` (requires `php-cli` + the GD
extension; `test/index.html` shows rendered output next to the 2011 baselines,
which differ only in font rasterization and logo alpha blending).

Below is the original upstream README.

Project discontinued
====================

I'm sorry to say that I don't have sufficient interest in continuing to develop Libchart, and I'm no longer supporting it. 


Libchart - Simple PHP chart drawing library
===========================================

Libchart is a free chart creation PHP library, that is easy to use.

Features
==========

    * Bar charts (horizontal or vertical).
    * Pie charts.
    * Line charts.
    * Compatibility with PHP 5.

Dependencies
============

    * PHP 5, compiled with:
    * GD 2+
    * FreeType 2+

Installation
============

In order to use Libchart, unpack the archive in you project directory and
include libchart.php. Please have a look at the demo files for more information.

You need to chmod 777 the "generated" directory in order to generate the demos.

There is also a tutorial available at the project homepage.

Contact info
============

WWW: http://naku.dohcrew.com/libchart/

MAIL: jm.tremeaux at gmail dot com
