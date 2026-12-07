<?php
/**
 * @file
 * @ingroup Extensions
 * @license GPL-2.0-or-later
 */

namespace MediaWiki\Extension\WEpoll;

use MediaWiki\Hook\ParserAfterTidyHook;

class Hooks implements ParserAfterTidyHook {
	/**
	 * Load the poll script and styles on pages that contain a poll.
	 *
	 * @inheritDoc
	 */
	public function onParserAfterTidy( $parser, &$text ) {
		if ( !str_contains( $text, 'WEPoll' ) ) {
			return;
		}
		$output = $parser->getOutput();
		$output->addModuleStyles( [ 'ext.WEpoll.styles' ] );
		$output->addModules( [ 'ext.WEpoll' ] );
	}
}
