<?php
/**
 * Minimal JetEngine CCT item handler fake for ACP transcript projector tests.
 *
 * @package WP_MCP_AI
 */

/**
 * Test double for the JetEngine CCT item handler.
 */
class WP_MCP_AI_Test_ACP_CCT_Handler {

	/**
	 * Recorded update_item() calls.
	 *
	 * @var array
	 */
	public $records = array();

	/**
	 * Return value for update_item().
	 *
	 * @var mixed
	 */
	public $result = 101;

	/**
	 * Throw from update_item() when set.
	 *
	 * @var Throwable|null
	 */
	public $throw = null;

	/**
	 * Persist a record.
	 *
	 * @param array $record CCT record.
	 * @return mixed
	 * @throws Throwable When the fake is configured to throw.
	 */
	public function update_item( $record ) {
		if ( null !== $this->throw ) {
			throw $this->throw;
		}

		$this->records[] = $record;

		return $this->result;
	}
}
