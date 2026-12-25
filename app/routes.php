<?php

declare(strict_types=1);

use Hub\Accounts\AuthController;
use Hub\Bookings\BookingController;
use Hub\Admin\AdminController;
use Hub\Core\Config;
use Hub\Core\Router;
use Hub\Payments\PaymentController;
use Hub\Payments\WebhookController;
use Hub\Profiles\ProController;
use Hub\Profiles\PublicController;
use Hub\Work\JobController;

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
    $r->get('/pro/skills', fn () => ProController::skills());
    $r->post('/pro/skills', ProController::saveSkills(...));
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
    $r->get('/pro/jobs', JobController::forPro(...));

    $r->get('/jobs', JobController::mine(...));
    $r->get('/jobs/new', fn () => JobController::form());
    $r->post('/jobs/new', JobController::post(...));
    $r->get('/jobs/{reference}', fn (string $reference) => JobController::show($reference));
    $r->post('/jobs/{reference}/cancel', JobController::cancel(...));
    $r->post('/jobs/{reference}/bid', JobController::bid(...));
    $r->post('/jobs/{reference}/withdraw', JobController::withdraw(...));
    $r->post('/jobs/{reference}/accept', JobController::accept(...));

    $r->get('/book/{service}', fn (string $service) => BookingController::form($service));
    $r->post('/book/{service}', BookingController::create(...));
    $r->get('/bookings', BookingController::mine(...));
    $r->get('/bookings/{reference}', fn (string $reference) => BookingController::show($reference));
    $r->post('/bookings/{reference}/quote', BookingController::sendQuote(...));
    $r->post('/bookings/{reference}/accept', BookingController::acceptQuote(...));
    $r->post('/bookings/{reference}/cancel', BookingController::cancel(...));
    $r->get('/bookings/{reference}/pay', fn (string $reference) => PaymentController::form($reference));
    $r->post('/bookings/{reference}/pay', PaymentController::pay(...));
    $r->post('/bookings/{reference}/finish', BookingController::finish(...));
    $r->post('/bookings/{reference}/done', BookingController::confirmDone(...));
    $r->post('/bookings/{reference}/problem', BookingController::reportProblem(...));
    $r->post('/bookings/{reference}/review', BookingController::review(...));
    $r->get('/done/{token}', BookingController::doneLink(...));
    $r->post('/done/{token}', BookingController::confirmDoneLink(...));

    $r->get('/pro/wallet', fn () => PaymentController::wallet());
    $r->post('/pro/wallet/cash-out', PaymentController::cashOut(...));
    $r->post('/pro/wallet/top-up', PaymentController::topUp(...));
    $r->hook('/webhooks/snippe', WebhookController::snippe(...));
    if (Config::isLocal()) {
        $r->post('/test-payments/{id}', PaymentController::testResult(...));
    }

    $r->get('/admin', AdminController::home(...));
    $r->post('/admin/problems/{id}', AdminController::resolve(...));
    $r->post('/admin/payouts/{id}/paid', AdminController::payoutPaid(...));
    $r->post('/admin/pros/{id}/trust', AdminController::setTrust(...));
    $r->post('/admin/settings', AdminController::saveSettings(...));
    $r->post('/admin/bidding', AdminController::saveBidding(...));
};
