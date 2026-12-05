=== Plugin Boilerplate ===
Contributors: angelorocha
Tags: boilerplate, development, plugin
Requires at least: 6.1
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A starter template for developing WordPress plugins with separate admin and public components.

== Description ==

This is a development boilerplate, not a completed plugin for publication. It provides a PHP foundation, asset build tools, automated tests and a distribution workflow. Create a separately named plugin from this template and implement its own functionality before submission.

== Installation ==

1. Prepare the derived plugin and compile its assets in the development environment.
2. Build the installable ZIP using the documented distribution command.
3. Upload that ZIP to an isolated WordPress test site and activate the plugin.

== Frequently Asked Questions ==

= Does the installed plugin need development tools? =

No. The generic runtime uses its packaged PHP files, Composer namespace manifest and compiled assets. Development tools are not part of the installable distribution.

= Is this template ready for WordPress.org publication? =

No. Complete the derived plugin's identity, functionality, verified compatibility, public source link and listing metadata first.

== Development ==

See README.md in the development repository for setup, identity customization, commands, tests, build and distribution. Before publishing a plugin based on this boilerplate, replace this section with the actual public development repository URL, including readable source and build instructions for the exact release.

The inherited Tested up to value in this generic template is a placeholder pending verification from actual WordPress integration results. Confirm or replace it before publication. The declared WordPress and PHP minimums are compatibility targets, not a claim of exhaustive integration coverage.

== Changelog ==

= 1.0.0 =
* Initial boilerplate version.
