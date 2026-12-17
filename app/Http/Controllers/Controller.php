<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // $this->authorize(...) di controller: cek Policy, 403 bila tidak berhak (tech.md §8 S5, S6)
    use AuthorizesRequests;
}
