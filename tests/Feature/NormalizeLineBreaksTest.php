<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::post('/line-breaks', fn (Request $request): array => $request->validate([
        'body' => ['required', 'string', 'max:5'],
        'lines.*' => ['string'],
    ]));
});

it('counts a line break from a browser as one character', function () {
    $this->post('/line-breaks', ['body' => "ab\r\ncd", 'lines' => ["a\r\nb"]])
        ->assertOk()
        ->assertExactJson(['body' => "ab\ncd", 'lines' => ["a\nb"]]);
});

it('does the same for a JSON request', function () {
    $this->postJson('/line-breaks', ['body' => "ab\r\ncd"])
        ->assertOk()
        ->assertExactJson(['body' => "ab\ncd"]);
});
