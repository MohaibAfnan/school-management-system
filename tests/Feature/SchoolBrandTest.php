<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SchoolScenario;

beforeEach(function () {
    $this->withoutVite();
});

test('school admin can update school identity and privately replace its logo', function () {
    Storage::fake('local');
    $scenario = SchoolScenario::create();
    $school = $scenario['school'];
    $admin = $scenario['admin'];
    $this->actingAs($admin)->get('/admin/school-settings')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('school-admin/SchoolSettings')->where('school.name', 'Test School'));

    $details = ['name' => 'New School Name', 'email' => $school->email, 'phone' => $school->phone,
        'address' => $school->address, 'city' => $school->city, 'province' => $school->province,
        'country' => $school->country, 'education_zone' => 'Winter'];
    $this->post('/admin/school-settings', $details + ['logo' => UploadedFile::fake()->image('school.png', 100, 100)])
        ->assertRedirect()->assertSessionHasNoErrors();
    $school->refresh();
    expect($school->name)->toBe('New School Name')->and($school->education_zone)->toBe('Winter');
    Storage::disk('local')->assertExists($school->logo_path);
    $firstLogo = $school->logo_path;
    $response = $this->get('/school-brand/logo')->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('private');

    $this->post('/admin/school-settings', $details + ['logo' => UploadedFile::fake()->image('new.png', 100, 100)])
        ->assertRedirect()->assertSessionHasNoErrors();
    $school->refresh();
    Storage::disk('local')->assertExists($school->logo_path);
    Storage::disk('local')->assertMissing($firstLogo);
    $this->post('/admin/school-settings', $details + ['remove_logo' => true])->assertRedirect()->assertSessionHasNoErrors();
    $school->refresh();
    expect($school->logo_path)->toBeNull();
    $this->get('/school-brand/logo')->assertNotFound();
});

test('school settings and logos remain within the signed-in school', function () {
    Storage::fake('local');
    $first = SchoolScenario::create();
    $second = SchoolScenario::create();
    $this->actingAs($first['admin'])->post('/admin/school-settings', [
        'name' => 'First School', 'email' => $first['school']->email, 'phone' => $first['school']->phone,
        'address' => $first['school']->address, 'city' => $first['school']->city,
        'province' => $first['school']->province, 'country' => $first['school']->country,
        'logo' => UploadedFile::fake()->image('first.png', 100, 100),
    ])->assertSessionHasNoErrors();

    $this->actingAs($second['admin'])->get('/school-brand/logo')->assertNotFound();
    $this->get('/admin/school-settings')->assertInertia(fn (Assert $page) => $page->where('school.name', 'Test School'));
    expect($second['school']->fresh()->name)->toBe('Test School');
});

test('school logo upload rejects non-image files', function () {
    Storage::fake('local');
    $scenario = SchoolScenario::create();
    $school = $scenario['school'];
    $this->actingAs($scenario['admin'])->post('/admin/school-settings', [
        'name' => 'Changed Name', 'email' => $school->email, 'phone' => $school->phone,
        'address' => $school->address, 'city' => $school->city,
        'province' => $school->province, 'country' => $school->country,
        'logo' => UploadedFile::fake()->create('fake.png', 2, 'text/plain'),
    ])->assertSessionHasErrors('logo');

    expect($school->fresh()->name)->toBe('Test School');
});
