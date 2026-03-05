<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/course-complete', function () {
    return view('course-complete');
});

// SCORM wrapper entry point — served by PHP to inject config variables
Route::get('/scorm-wrapper/{courseId?}', function (string $courseId = '') {
    return view('scorm-wrapper', ['courseId' => $courseId]);
})->name('scorm.wrapper');
