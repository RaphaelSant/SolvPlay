<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventSearchController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GeoController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Organizer;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ParticipationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TvController;
use App\Http\Controllers\Webhook\AsaasWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Público
|--------------------------------------------------------------------------
*/
Route::get('/', MapController::class)->name('home');
Route::get('/manifest.webmanifest', \App\Http\Controllers\ManifestController::class)->name('manifest');
Route::get('/api/events', EventSearchController::class)->middleware('throttle:120,1')->name('api.events');
Route::get('/partidas/{event}', [EventController::class, 'show'])->name('events.show');
Route::get('/partidas/{event}/ao-vivo', [EventController::class, 'live'])->name('events.live');
Route::get('/partidas/{event}/ao-vivo.json', [EventController::class, 'liveData'])->middleware('throttle:60,1')->name('events.live.data');
Route::get('/tv', [TvController::class, 'show'])->middleware('throttle:20,1')->name('tv.show');
Route::get('/tv/status', [TvController::class, 'status'])->middleware('throttle:90,1')->name('tv.status');
Route::get('/relatorio/{report}', [ReportController::class, 'show'])->name('reports.show');
Route::get('/planos', [BillingController::class, 'plans'])->name('plans');
Route::get('/privacidade', [PageController::class, 'privacy'])->name('privacy');
Route::get('/termos', [PageController::class, 'terms'])->name('terms');
Route::get('/jogadores/{user}', [ProfileController::class, 'show'])->name('players.show');

Route::post('/webhooks/asaas', AsaasWebhookController::class)->middleware('throttle:240,1')->name('webhooks.asaas');

/*
|--------------------------------------------------------------------------
| Autenticação
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/entrar', [Auth\LoginController::class, 'create'])->name('login');
    Route::post('/entrar', [Auth\LoginController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/cadastro', [Auth\RegisterController::class, 'create'])->name('register');
    Route::post('/cadastro', [Auth\RegisterController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/esqueci-senha', [Auth\PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/esqueci-senha', [Auth\PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/redefinir-senha/{token}', [Auth\PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/redefinir-senha', [Auth\PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/sair', [Auth\LoginController::class, 'destroy'])->name('logout');
    Route::get('/confirmar-senha', [Auth\ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirmar-senha', [Auth\ConfirmPasswordController::class, 'store'])->middleware('throttle:6,1');

    // Geocodificação (proxy com cache para o Nominatim)
    Route::get('/geo/search', [GeoController::class, 'search'])->middleware('throttle:30,1')->name('geo.search');
    Route::get('/geo/reverse', [GeoController::class, 'reverse'])->middleware('throttle:30,1')->name('geo.reverse');

    // Conectar TV ao telão (celular do organizador)
    Route::get('/tv/parear/{code?}', [TvController::class, 'pairForm'])->name('tv.pair');
    Route::post('/tv/parear', [TvController::class, 'pair'])->middleware('throttle:20,1')->name('tv.pair.store');

    // Painel do jogador
    Route::get('/painel', DashboardController::class)->name('dashboard');

    // Perfil e LGPD
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/perfil/senha', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/perfil/organizador', [ProfileController::class, 'becomeOrganizer'])->name('profile.organizer');
    Route::get('/perfil/meus-dados', [ProfileController::class, 'export'])->middleware('throttle:5,1')->name('profile.export');
    Route::delete('/perfil', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Notificações
    Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notificacoes/contagem', [NotificationController::class, 'count'])->name('notifications.count');
    Route::post('/notificacoes/ler', [NotificationController::class, 'readAll'])->name('notifications.read');

    // Participação
    Route::post('/partidas/{event}/participar', [ParticipationController::class, 'store'])->middleware('throttle:20,1')->name('participations.store');
    Route::post('/participacoes/{participant}/confirmar', [ParticipationController::class, 'confirm'])->name('participations.confirm');
    Route::delete('/participacoes/{participant}', [ParticipationController::class, 'destroy'])->name('participations.destroy');
    Route::post('/partidas/{event}/avaliar', [FeedbackController::class, 'player'])->middleware('throttle:20,1')->name('feedback.player');

    // Assinatura / pagamentos
    Route::get('/assinatura', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/assinatura/documento', [BillingController::class, 'document'])->name('billing.document');
    Route::post('/assinatura/checkout/{plan:slug}', [BillingController::class, 'checkout'])->middleware('throttle:6,1')->name('billing.checkout');
    Route::get('/assinatura/pagamento/{payment}', [BillingController::class, 'payment'])->name('billing.payment');
    Route::get('/assinatura/pagamento/{payment}/status', [BillingController::class, 'status'])->middleware('throttle:30,1')->name('billing.status');
    Route::post('/assinatura/cancelar', [BillingController::class, 'cancel'])->name('billing.cancel');

    /*
    |----------------------------------------------------------------------
    | Organizador
    |----------------------------------------------------------------------
    */
    Route::middleware('role:organizer,superadmin')->prefix('organizador')->name('organizer.')->group(function () {
        Route::get('/', Organizer\DashboardController::class)->name('dashboard');
        Route::get('/partidas/criar', [Organizer\EventController::class, 'create'])->name('events.create');
        Route::post('/partidas', [Organizer\EventController::class, 'store'])->name('events.store');
        Route::get('/partidas/{event}/editar', [Organizer\EventController::class, 'edit'])->name('events.edit');
        Route::put('/partidas/{event}', [Organizer\EventController::class, 'update'])->name('events.update');
        Route::post('/partidas/{event}/cancelar', [Organizer\EventController::class, 'cancel'])->name('events.cancel');
        Route::post('/partidas/{event}/duplicar', [Organizer\EventController::class, 'duplicate'])->name('events.duplicate');
    });

    /*
    |----------------------------------------------------------------------
    | Operação da partida — dono ou co-organizador (qualquer papel).
    | Cada ação é protegida pela policy `manage` (ou `own`) do evento.
    |----------------------------------------------------------------------
    */
    Route::prefix('organizador')->name('organizer.')->group(function () {
        // co-organizadores
        Route::post('/partidas/{event}/organizadores', [Organizer\ManagerController::class, 'store'])->middleware('throttle:20,1')->name('managers.store');
        Route::delete('/partidas/{event}/organizadores/{user}', [Organizer\ManagerController::class, 'destroy'])->name('managers.destroy');

        Route::get('/partidas/{event}/gerenciar', [Organizer\ManageController::class, 'show'])->name('events.manage');
        Route::get('/partidas/{event}/estado', [Organizer\ManageController::class, 'state'])->name('events.state');
        Route::get('/partidas/{event}/estatisticas.csv', [Organizer\ManageController::class, 'exportCsv'])->name('events.export');

        // participantes
        Route::post('/partidas/{event}/avulso', [Organizer\ParticipantController::class, 'guest'])->name('participants.guest');
        Route::post('/partidas/{event}/me-incluir', [Organizer\ParticipantController::class, 'self'])->name('participants.self');
        Route::post('/participantes/{participant}/{action}', [Organizer\ParticipantController::class, 'action'])
            ->whereIn('action', ['approve', 'reject', 'checkin', 'undo-checkin', 'rating', 'remove', 'paid', 'unpaid'])->name('participants.action');

        // times
        Route::post('/partidas/{event}/times', [Organizer\TeamController::class, 'build'])->name('teams.build');
        Route::post('/partidas/{event}/times/mover', [Organizer\TeamController::class, 'move'])->name('teams.move');
        Route::post('/partidas/{event}/times/fechar', [Organizer\TeamController::class, 'lock'])->name('teams.lock');
        Route::post('/partidas/{event}/participantes/{participant}/encaixar', [Organizer\TeamController::class, 'placeLate'])->name('teams.late');
        Route::patch('/times/{team}', [Organizer\TeamController::class, 'rename'])->name('teams.rename');

        // rodadas e jogos
        Route::post('/partidas/{event}/rodadas', [Organizer\GameController::class, 'round'])->name('games.round');
        Route::post('/partidas/{event}/proximo-jogo', [Organizer\GameController::class, 'next'])->name('games.next');
        Route::post('/jogos/{game}/iniciar', [Organizer\GameController::class, 'start'])->name('games.start');
        Route::post('/jogos/{game}/cronometro', [Organizer\GameController::class, 'timer'])->name('games.timer');
        Route::post('/jogos/{game}/substituir', [Organizer\GameController::class, 'substitute'])->name('games.substitute');
        Route::post('/jogos/{game}/lances', [Organizer\GameController::class, 'play'])->name('games.play');
        Route::delete('/lances/{play}', [Organizer\GameController::class, 'removePlay'])->name('games.play.destroy');
        Route::post('/jogos/{game}/encerrar', [Organizer\GameController::class, 'finish'])->name('games.finish');
        Route::post('/jogos/{game}/reabrir', [Organizer\GameController::class, 'reopen'])->name('games.reopen');
        Route::delete('/jogos/{game}', [Organizer\GameController::class, 'destroy'])->name('games.destroy');
        Route::post('/partidas/{event}/finalizar', [Organizer\GameController::class, 'finishEvent'])->name('events.finish');
        Route::post('/partidas/{event}/link-telao', [Organizer\GameController::class, 'liveLink'])->middleware('throttle:20,1')->name('events.live-link');
        Route::post('/partidas/{event}/regra-empate', [Organizer\GameController::class, 'drawRule'])->name('events.draw-rule');
        Route::post('/partidas/{event}/relatorio', [Organizer\GameController::class, 'regenerateReport'])->name('events.report');
        Route::post('/partidas/{event}/feedback', [FeedbackController::class, 'organizer'])->middleware('throttle:20,1')->name('events.feedback');
    });

    /*
    |----------------------------------------------------------------------
    | Superadmin — área exclusiva do criador do SolvPlay
    |----------------------------------------------------------------------
    */
    Route::middleware('role:superadmin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');

        Route::get('/usuarios', [Admin\UserController::class, 'index'])->name('users.index');
        Route::get('/usuarios/{user}', [Admin\UserController::class, 'show'])->name('users.show');
        Route::patch('/usuarios/{user}', [Admin\UserController::class, 'update'])->middleware('password.confirm')->name('users.update');

        Route::get('/partidas', [Admin\EventController::class, 'index'])->name('events.index');
        Route::post('/partidas/{event}/cancelar', [Admin\EventController::class, 'cancel'])->name('events.cancel');

        Route::get('/feedback', [Admin\FeedbackController::class, 'index'])->name('feedback.index');

        Route::get('/planos', [Admin\PlanController::class, 'index'])->name('plans.index');
        Route::get('/planos/novo', [Admin\PlanController::class, 'create'])->name('plans.create');
        Route::post('/planos', [Admin\PlanController::class, 'store'])->name('plans.store');
        Route::get('/planos/{plan}/editar', [Admin\PlanController::class, 'edit'])->name('plans.edit');
        Route::put('/planos/{plan}', [Admin\PlanController::class, 'update'])->name('plans.update');

        Route::get('/funcionalidades', [Admin\FeatureController::class, 'index'])->name('features.index');
        Route::put('/funcionalidades', [Admin\FeatureController::class, 'update'])->name('features.update');

        Route::get('/financeiro', [Admin\FinanceController::class, 'index'])->name('finance.index');
        Route::get('/financeiro/transacoes', [Admin\FinanceController::class, 'transactions'])->name('finance.transactions');
        Route::get('/financeiro/transacoes/exportar', [Admin\FinanceController::class, 'export'])->middleware('password.confirm')->name('finance.export');
        Route::get('/financeiro/transacoes/{payment}', [Admin\FinanceController::class, 'show'])->name('finance.show');
        Route::post('/financeiro/transacoes/{payment}/sincronizar', [Admin\FinanceController::class, 'sync'])->name('finance.sync');
        Route::get('/financeiro/assinaturas', [Admin\FinanceController::class, 'subscriptions'])->name('finance.subscriptions');
        Route::post('/financeiro/assinaturas/{subscription}/cancelar', [Admin\FinanceController::class, 'cancelSubscription'])->middleware('password.confirm')->name('finance.subscriptions.cancel');
        Route::post('/financeiro/conciliar', [Admin\FinanceController::class, 'reconcile'])->middleware('throttle:3,1')->name('finance.reconcile');
        Route::get('/financeiro/webhooks', [Admin\FinanceController::class, 'webhooks'])->name('finance.webhooks');

        Route::get('/configuracoes/asaas', [Admin\SettingsController::class, 'edit'])->middleware('password.confirm')->name('settings.asaas');
        Route::put('/configuracoes/asaas', [Admin\SettingsController::class, 'update'])->middleware('password.confirm')->name('settings.asaas.update');
        Route::post('/configuracoes/asaas/testar', [Admin\SettingsController::class, 'test'])->middleware('throttle:6,1')->name('settings.asaas.test');

        Route::get('/auditoria', [Admin\AuditController::class, 'index'])->name('audit.index');
        Route::get('/auditoria/{log}', [Admin\AuditController::class, 'show'])->name('audit.show');
    });
});
