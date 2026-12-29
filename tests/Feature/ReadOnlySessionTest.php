<?php

use App\Http\Middleware\ReadOnlySession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Route;

it('keeps the flashed form error when a photo loads between the post and the redirect', function () {
    $handler = new ArraySessionHandler(120);
    $open = function () use ($handler): Store {
        $s = new Store('t', $handler, str_repeat('a', 40));
        $s->start();

        return $s;
    };
    $post = $open();
    $post->flash('xato', 'Kamida 10 belgi');
    $post->save();

    foreach (range(1, 2) as $ignored) { // ikkita rasm: ikkinchisi xabarni o‘chirardi
        $request = Request::create('/rasm');
        $request->setLaravelSession($photo = $open());
        (new ReadOnlySession)->handle($request, fn () => new Response);
        $photo->save();
    }

    expect($open()->get('xato'))->toBe('Kamida 10 belgi');
});

it('guards every file route', function (string $name) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain(ReadOnlySession::class);
})->with(['masters.certificate', 'masters.review-photo', 'orders.file', 'orders.estimate.pdf', 'admin.verification.file', 'admin.certificates.file']);
