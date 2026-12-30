<?php

namespace Horizon\Http;

use Horizon\Http\Request;
use Horizon\Http\Response;

abstract class Middleware {

	/**
	 * The methods that this middleware will be invoked for. Defaults to all methods.
	 *
	 * @var string[]
	 */
	public $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

	/**
	 * Run afterExecute when the request throws an exception.
	 *
	 * @var bool
	 */
	protected $afterErrors = false;

	/**
	 * Override afterErrors for fatal errors, or inherit it when null.
	 *
	 * @var bool|null
	 */
	protected $afterFatalErrors = null;

	/**
	 * @param bool $fatal
	 * @return bool
	 */
	public function shouldRunAfterError($fatal = false) {
		return $fatal && !is_null($this->afterFatalErrors) ? $this->afterFatalErrors : $this->afterErrors;
	}

	/**
	 * Invoked before the controller for the current request is executed.
	 *
	 * @param Request $request
	 * @param Response $response
	 * @return void
	 */
	public function beforeExecute(Request $request, Response $response) {

	}

	/**
	 * Invoked after a successful controller, and optionally on failure.
	 *
	 * @param Request $request
	 * @param Response $response
	 * @return void
	 */
	public function afterExecute(Request $request, Response $response) {

	}

}
