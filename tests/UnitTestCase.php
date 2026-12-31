<?php

namespace Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Boot the Laravel container for facades and validation, without routing
 * requests, running migrations or allowing SQL in component tests.
 */
abstract class UnitTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::connection()->beforeExecuting(function () {
            throw new LogicException('Database queries belong in the feature suite.');
        });
    }

    protected function form(array $data = [], ?object $user = null): Request
    {
        $request = Request::create('/', 'POST', $data);
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(session()->driver());

        return $request;
    }
}
