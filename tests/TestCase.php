<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Bertukar pengguna dalam satu ujian = log masuk baharu, jadi cap kata laluan pengguna terdahulu dibuang. */
    public function be(Authenticatable $user, $guard = null)
    {
        $this->startSession();
        $this->app['session']->forget('password_hash_' . ($guard ?? config('auth.defaults.guard')));
        return parent::be($user, $guard);
    }
}
