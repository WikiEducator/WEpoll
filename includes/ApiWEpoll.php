<?php
/**
 * @file
 * @ingroup Extensions
 * @author Jim Tittsler <jimt@oer.me>
 * @license GPL-2.0-or-later
 */

namespace MediaWiki\Extension\WEpoll;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiMain;
use MediaWiki\Api\ApiResult;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\Rdbms\IConnectionProvider;
use Wikimedia\Rdbms\IReadableDatabase;

/**
 * action=wepoll: record a logged in user's votes in a poll and
 * report the current results.
 *
 * The module prefix is "po", so the parameters declared here as
 * "ll" and "vote" are sent by clients as "poll" and "povote".
 */
class ApiWEpoll extends ApiBase {
	/** Upper limit on question:vote pairs in one request */
	private const MAX_VOTE_PAIRS = 100;

	private IConnectionProvider $connectionProvider;

	public function __construct(
		ApiMain $mainModule,
		string $moduleName,
		IConnectionProvider $connectionProvider
	) {
		parent::__construct( $mainModule, $moduleName, 'po' );
		$this->connectionProvider = $connectionProvider;
	}

	public function execute() {
		$userId = $this->getUser()->getId();
		$params = $this->extractRequestParams();
		$poll = $params['ll'];

		if ( !preg_match( '/^[0-9a-f]{40}$/', $poll ) ) {
			$this->dieWithError( 'apierror-wepoll-badpoll', 'badpid' );
		}

		$voting = $params['vote'] !== null;
		if ( $voting ) {
			if ( $userId <= 0 ) {
				$this->dieWithError( 'apierror-wepoll-mustbeloggedin', 'notloggedin' );
			}
			// parse and check every question:vote pair BEFORE touching
			// the table, so a malformed request can't delete the user's
			// existing vote and then fail to record a new one
			if ( !$params['vote'] ) {
				$this->dieWithError( 'apierror-wepoll-badvote', 'badvote' );
			}
			$dbw = $this->connectionProvider->getPrimaryDatabase();
			$now = $dbw->timestamp();
			$rows = [];
			foreach ( $params['vote'] as $vote ) {
				if ( !preg_match( '/^(\d{1,5}):(\d{1,5})$/', $vote, $m ) ) {
					$this->dieWithError( 'apierror-wepoll-badvote', 'badvote' );
				}
				$rows[] = [
					'po_id' => $poll,
					'po_q' => (int)$m[1],
					'po_user_id' => $userId,
					'po_vote' => (int)$m[2],
					'po_timestamp' => $now,
				];
			}
			// replace this user's old votes with the new ones
			$dbw->startAtomic( __METHOD__ );
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wepoll' )
				->where( [ 'po_id' => $poll, 'po_user_id' => $userId ] )
				->caller( __METHOD__ )
				->execute();
			$dbw->newInsertQueryBuilder()
				->insertInto( 'wepoll' )
				->rows( $rows )
				->caller( __METHOD__ )
				->execute();
			$dbw->endAtomic( __METHOD__ );
			// report the results including the vote just recorded,
			// even if the replicas are lagging
			$dbr = $dbw;
		} else {
			$dbr = $this->connectionProvider->getReplicaDatabase();
		}

		$data = [
			'poll' => $poll,
			'votes' => $this->getVotes( $dbr, $poll ),
			'uservote' => $this->getUserVotes( $dbr, $poll, $userId ),
			'voters' => $this->getVoters( $dbr, $poll ),
		];
		ApiResult::setIndexedTagName( $data, 'poll' );
		$this->getResult()->addValue( 'poll', $this->getModuleName(), $data );
	}

	/**
	 * @param IReadableDatabase $dbr
	 * @param string $poll
	 * @return int[][] list of [ question, response, count ]
	 */
	private function getVotes( IReadableDatabase $dbr, string $poll ): array {
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'po_q', 'po_vote', 'po_count' => 'COUNT(*)' ] )
			->from( 'wepoll' )
			->where( [ 'po_id' => $poll ] )
			->groupBy( [ 'po_q', 'po_vote' ] )
			->orderBy( [ 'po_q', 'po_vote' ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$votes = [];
		foreach ( $res as $row ) {
			$votes[] = [ (int)$row->po_q, (int)$row->po_vote, (int)$row->po_count ];
		}
		return $votes;
	}

	/**
	 * @param IReadableDatabase $dbr
	 * @param string $poll
	 * @param int $userId
	 * @return int[][] list of [ question, response ]
	 */
	private function getUserVotes( IReadableDatabase $dbr, string $poll, int $userId ): array {
		if ( $userId <= 0 ) {
			return [];
		}
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'po_q', 'po_vote' ] )
			->distinct()
			->from( 'wepoll' )
			->where( [ 'po_id' => $poll, 'po_user_id' => $userId ] )
			->orderBy( [ 'po_q', 'po_vote' ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$votes = [];
		foreach ( $res as $row ) {
			$votes[] = [ (int)$row->po_q, (int)$row->po_vote ];
		}
		return $votes;
	}

	/**
	 * @param IReadableDatabase $dbr
	 * @param string $poll
	 * @return int[][] list of [ question, number of distinct voters ]
	 */
	private function getVoters( IReadableDatabase $dbr, string $poll ): array {
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'po_q', 'voters' => 'COUNT(DISTINCT po_user_id)' ] )
			->from( 'wepoll' )
			->where( [ 'po_id' => $poll ] )
			->groupBy( 'po_q' )
			->orderBy( 'po_q' )
			->caller( __METHOD__ )
			->fetchResultSet();
		$voters = [];
		foreach ( $res as $row ) {
			$voters[] = [ (int)$row->po_q, (int)$row->voters ];
		}
		return $voters;
	}

	/**
	 * The token parameter is not prefixed, so that clients can use
	 * mw.Api's postWithToken().
	 *
	 * @param string|string[] $paramName
	 * @return string|string[]
	 */
	public function encodeParamName( $paramName ) {
		if ( $paramName === 'token' ) {
			return $paramName;
		}
		return parent::encodeParamName( $paramName );
	}

	private function isVoteRequest(): bool {
		return $this->getRequest()->getCheck( $this->encodeParamName( 'vote' ) );
	}

	/**
	 * Only voting needs a token (and so must be POSTed); anyone may
	 * read the results.
	 *
	 * @return string|false
	 */
	public function needsToken() {
		return $this->isVoteRequest() ? 'csrf' : false;
	}

	/**
	 * Voting writes to the database, so declare it: the API then refuses
	 * votes while the wiki is read-only. Reading results stays allowed.
	 *
	 * @return bool
	 */
	public function isWriteMode() {
		return $this->isVoteRequest();
	}

	public function getAllowedParams() {
		return [
			'll' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_REQUIRED => true,
			],
			'vote' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_ISMULTI => true,
				ParamValidator::PARAM_ISMULTI_LIMIT1 => self::MAX_VOTE_PAIRS,
				ParamValidator::PARAM_ISMULTI_LIMIT2 => self::MAX_VOTE_PAIRS,
			],
			'token' => [
				ParamValidator::PARAM_TYPE => 'string',
			],
		];
	}

	protected function getExamplesMessages() {
		$poll = 'da39a3ee5e6b4b0d3255bfef95601890afd80709';
		return [
			"action=wepoll&poll=$poll"
				=> 'apihelp-wepoll-example-results',
			"action=wepoll&poll=$poll&povote=0:1|1:2&token=123ABC"
				=> 'apihelp-wepoll-example-vote',
		];
	}

	public function getHelpUrls() {
		return 'https://wikieducator.org/Extension:WEPoll';
	}
}
