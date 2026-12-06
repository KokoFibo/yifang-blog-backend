<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class UserManualController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Manual/Index');
    }
}
