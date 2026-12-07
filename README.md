# WEpoll

WEpoll is a database-backed tool for wiki-based polling.
These files are part of the
[Widget:Poll](https://wikieducator.org/Widget:Poll).

## Requirements

* MediaWiki 1.43 or later (PHP 8.1 or later)
* the [Widgets](https://www.mediawiki.org/wiki/Extension:Widgets) extension

## Installation

1. Put this directory in `extensions/WEpoll` and add to `LocalSettings.php`:

       wfLoadExtension( 'WEpoll' );

2. Create the `wepoll` table:

       php maintenance/run.php update

3. Copy `wiki/Widget:Poll` to the wiki page of that name
   (`scripts/sync-widget.sh push`).

## Example / Testing

A playground page is [here](https://wikieducator.org/User:JimTittsler/Poll).
