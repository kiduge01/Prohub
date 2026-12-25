<?php

declare(strict_types=1);

use Hub\Accounts\AuthController;
use Hub\Bookings\BookingController;
use Hub\Core\Router;
use Hub\Profiles\ProController;
use Hub\Profiles\PublicController;

return function (Router $r): void {
    $r->get('/', PublicController::home(...));
    $r->get('/search', PublicController::search(...));
    $r->get('/p/{slug}', PublicController::pro(...));

    $r->get('/login', AuthController::phoneForm(...));
    $r->post('/login', AuthController::sendCode(...));
    $r->get('/login/code', fn () => AuthController::codeForm());
    $r->post('/login/code', AuthController::checkCode(...));
    $r->get('/join', AuthController::joinForm(...));
    $r->post('/join', AuthController::join(...));
    $r->post('/logout', AuthController::logout(...));

    $r->get('/pro', ProController::dashboard(...));
    $r->get('/pro/profile', fn () => ProController::profileForm());
    $r->post('/pro/profile', ProController::saveProfile(...));
    $r->get('/pro/services', ProController::services(...));
    $r->get('/pro/services/{id}', fn (string $id) => ProController::serviceForm($id));
    $r->post('/pro/services/{id}', ProController::saveService(...));
    $r->post('/pro/services/{id}/remove', ProController::removeService(...));
    $r->get('/pro/portfolio', fn () => ProController::portfolio());
    $r->post('/pro/portfolio', ProController::addPortfolioItem(...));
    $r->post('/pro/portfolio/{id}/remove', ProController::removePortfolioItem(...));
    $r->get('/pro/hours', ProController::hours(...));
    $r->post('/pro/hours', ProController::saveHours(...));
    $r->post('/pro/days-off', ProController::blockDate(...));
    $r->post('/pro/days-off/remove', ProController::unblockDate(...));
    $r->post('/pro/publish', ProController::publish(...));
    $r->post('/pro/unpublish', ProController::unpublish(...));
    $r->get('/pro/bookings', BookingController::forPro(...));

    $r->get('/book/{service}', fn (string $service) => BookingController::form($service));
    $r->post('/book/{service}', BookingController::create(...));
    $r->get('/bookings', BookingController::mine(...));
    $r->get('/bookings/{reference}', fn (string $reference) => BookingController::show($reference));
    $r->post('/bookings/{reference}/quote', BookingController::sendQuote(...));
    $r->post('/bookings/{reference}/accept', BookingController::acceptQuote(...));
    $r->post('/bookings/{reference}/cancel', BookingController::cancel(...));
};
