<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourierSetting;
use Illuminate\Http\Request;

class CourierSettingController extends Controller
{
    public function index()
    {
        return CourierSetting::all();
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            '*.provider' => ['required', 'string', 'exists:courier_settings,provider'],
            '*.api_key' => ['nullable', 'string', 'max:255'],
            '*.api_secret' => ['nullable', 'string', 'max:255'],
            '*.mode' => ['required', 'string', 'in:test,live'],
            '*.enabled' => ['required', 'boolean'],
        ]);

        foreach ($validated as $setting) {
            CourierSetting::updateOrCreate(
                ['provider' => $setting['provider']],
                $setting
            );
        }

        return response()->json(['message' => 'Courier settings updated successfully.']);
    }

class CourierSettingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}