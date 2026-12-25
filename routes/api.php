<?php

use App\Http\Controllers\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DoctorController as AdminDoctorController;
use App\Http\Controllers\Admin\PatientController as AdminPatientController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\OAuthController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ResetPasswordController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SecondRegistrationController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\UserSettingsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


Route::get('/', function () {
    return 'hello';
});

// Patient booking actions (must be declared before the apiResource)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/appointments/checkout', [AppointmentController::class, 'checkout']);
    Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
    Route::patch('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule']);
    Route::post('/appointments/{appointment}/review', [AppointmentController::class, 'review']);

    Route::get('/user/notification-preferences', [NotificationPreferenceController::class, 'show']);
    Route::put('/user/notification-preferences', [NotificationPreferenceController::class, 'update']);
});

Route::apiResource('appointments', AppointmentController::class)->except(['update']);
Route::get('user-appointments', [AppointmentController::class, 'userAppointments'])->middleware('auth:sanctum');

// Public catalogue, availability, reviews, contact
Route::get('/services', [CatalogueController::class, 'services']);
Route::get('/doctors', [CatalogueController::class, 'doctors']);
Route::get('/availability', AvailabilityController::class)->middleware('throttle:60,1');
Route::get('/reviews', [ReviewController::class, 'index']);
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1');

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/second-registration', [SecondRegistrationController::class, 'store'])->middleware('auth:sanctum');
Route::get('/user-second-registration', [SecondRegistrationController::class, 'show'])->middleware('auth:sanctum');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// Google / Facebook sign-in: redirect -> provider -> callback -> one-time code -> exchange
Route::middleware('throttle:oauth')->prefix('auth')->group(function () {
    Route::post('/exchange', [OAuthController::class, 'exchange']);
    Route::get('/{provider}/redirect', [OAuthController::class, 'redirect'])->whereIn('provider', ['google', 'facebook']);
    Route::get('/{provider}/callback', [OAuthController::class, 'callback'])->whereIn('provider', ['google', 'facebook']);
});

//Reset Password
Route::post('/forgot-password', [ResetPasswordController::class, 'sendResetLink'])->middleware('throttle:password-reset');
Route::post('/reset-password', [ResetPasswordController::class, 'resetPassword'])->middleware('throttle:password-reset');

//Stripe
Route::post('/create-payment-intent', [PaymentController::class, 'createIntent'])->middleware(['auth:sanctum', 'throttle:10,1']);
Route::post('/stripe/webhook', StripeWebhookController::class); // no auth - verified by signature

//Settings
Route::post('/update-avatar', [UserSettingsController::class, 'changeAvatar'])->middleware('auth:sanctum');
Route::post('/update-name', [UserSettingsController::class, 'changeName'])->middleware('auth:sanctum');
Route::post('/update-password', [UserSettingsController::class, 'changePassword'])->middleware(['auth:sanctum', 'throttle:password-change']);

//Admin part
Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    Route::get('/stats', [AdminDashboardController::class, 'stats']);

    Route::get('/appointments', [AdminController::class, 'index']);
    Route::get('/appointments/calendar', [AdminDashboardController::class, 'calendar']);
    Route::put('/appointments/{id}', [AdminController::class, 'updateAppointment']);
    Route::delete('/appointments/{id}', [AdminController::class, 'destroyAppointment']);

    Route::get('/users', [AdminController::class, 'indexUsers']);
    Route::get('/users/{user}', [AdminPatientController::class, 'show']);
    Route::delete('/users/{id}', [AdminController::class, 'destroyUser']);
    Route::post('/users/{user}/notes', [AdminPatientController::class, 'storeNote']);
    Route::delete('/notes/{note}', [AdminPatientController::class, 'destroyNote']);

    // Multipart forms send POST + _method=PUT for updates
    Route::get('/services', [AdminServiceController::class, 'index']);
    Route::post('/services', [AdminServiceController::class, 'store']);
    Route::match(['put', 'post'], '/services/{service}', [AdminServiceController::class, 'update']);
    Route::delete('/services/{service}', [AdminServiceController::class, 'destroy']);

    Route::get('/doctors', [AdminDoctorController::class, 'index']);
    Route::post('/doctors', [AdminDoctorController::class, 'store']);
    Route::match(['put', 'post'], '/doctors/{doctor}', [AdminDoctorController::class, 'update']);
    Route::delete('/doctors/{doctor}', [AdminDoctorController::class, 'destroy']);

    Route::get('/reviews', [AdminReviewController::class, 'index']);
    Route::patch('/reviews/{review}', [AdminReviewController::class, 'update']);
    Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy']);

    Route::get('/contact-messages', [AdminContactMessageController::class, 'index']);
    Route::patch('/contact-messages/{contactMessage}', [AdminContactMessageController::class, 'update']);
    Route::delete('/contact-messages/{contactMessage}', [AdminContactMessageController::class, 'destroy']);
});
