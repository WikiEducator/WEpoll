<?php
/**
 * @file
 * @ingroup Extensions
 * @license GPL-2.0-or-later
 */

namespace MediaWiki\Extension\WEpoll;

use MediaWiki\Installer\Hook\LoadExtensionSchemaUpdatesHook;

/**
 * Kept separate from Hooks: schema handlers run from update.php and
 * must not depend on services.
 */
class SchemaHooks implements LoadExtensionSchemaUpdatesHook {
	/**
	 * Create the wepoll table when maintenance/update.php is run.
	 *
	 * @inheritDoc
	 */
	public function onLoadExtensionSchemaUpdates( $updater ) {
		$updater->addExtensionTable( 'wepoll', dirname( __DIR__ ) . '/sql/wepoll.sql' );
	}
}
