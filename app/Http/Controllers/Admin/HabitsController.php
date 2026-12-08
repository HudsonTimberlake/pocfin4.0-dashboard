<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Api;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A5 Habits: are people keeping it up? Counts and percentages only, never names or amounts. */
class HabitsController extends Controller
{
    public function index(Request $request, Api $api): View
    {
        $filters = $request->validate([
            'platform' => ['nullable', 'in:ios,android'],
            'version' => ['nullable', 'string', 'max:20'],
        ]);

        return view('admin.habits', ['h' => $api->json('/admin/habits', array_filter($filters))]);
    }
}
