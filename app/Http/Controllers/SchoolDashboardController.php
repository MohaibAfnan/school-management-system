<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

class SchoolDashboardController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return redirect()->route('admin.students.index');
    }
}
