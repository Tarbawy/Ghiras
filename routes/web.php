<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardingController;
use App\Http\Controllers\Child\ChildController;
use App\Http\Controllers\Child\GameController as ChildGameController;
use App\Http\Controllers\Child\HadithController as ChildHadithController;
use App\Http\Controllers\Child\QuranController as ChildQuranController;
use App\Http\Controllers\Child\ReflectionController;
use App\Http\Controllers\Child\TogetherController as ChildTogetherController;
use App\Http\Controllers\GrowthController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\Parent\ActivityController;
use App\Http\Controllers\Parent\ApprovalController;
use App\Http\Controllers\Parent\BadgeController;
use App\Http\Controllers\Parent\BoardingPeriodController;
use App\Http\Controllers\Parent\ChildrenController;
use App\Http\Controllers\Parent\DashboardController;
use App\Http\Controllers\Parent\GameController;
use App\Http\Controllers\Parent\HadithController;
use App\Http\Controllers\Parent\MessageController;
use App\Http\Controllers\Parent\MissionController;
use App\Http\Controllers\Parent\PointsController;
use App\Http\Controllers\Parent\QuizController;
use App\Http\Controllers\Parent\QuranController;
use App\Http\Controllers\Parent\RecoveryController;
use App\Http\Controllers\Parent\ReportController;
use App\Http\Controllers\Parent\RewardController;
use App\Http\Controllers\Parent\SettingsController;
use App\Http\Controllers\Parent\ShopController;
use App\Http\Controllers\Parent\PlayController;
use App\Http\Controllers\Parent\TogetherController;
use Illuminate\Support\Facades\Route;

/*
| Ghiras | غِرَاس — laluan web (URL dalam Bahasa Melayu)
*/

Route::get('/', [AuthController::class, 'home'])->name('home');
Route::view('/luar-talian', 'offline')->name('offline');

// Pemasangan kali pertama melalui pelayar (tiada SSH diperlukan)
Route::get('/pasang', [InstallController::class, 'show'])->name('install');
Route::post('/pasang', [InstallController::class, 'store'])->middleware('throttle:10,1');

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('/masuk/anak', [AuthController::class, 'showChildLogin'])->name('login.child');
    Route::post('/masuk/anak', [AuthController::class, 'childLogin'])->middleware('throttle:20,1');
    Route::get('/profil', [AuthController::class, 'profiles'])->name('profiles');
    Route::post('/profil', [AuthController::class, 'profileLogin'])->middleware('throttle:20,1');
    Route::get('/daftar', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [AuthController::class, 'register'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [AuthController::class, 'logout'])->name('logout');
    Route::post('/tukar-profil', [AuthController::class, 'switchProfile'])->name('switch');

    // Tukar kata laluan sementara yang ditetapkan oleh pentadbir
    Route::get('/kata-laluan', [PasswordController::class, 'show'])->middleware('nostore')->name('password.change');
    Route::post('/kata-laluan', [PasswordController::class, 'update'])->middleware(['nostore', 'throttle:10,1']);

    // Notifikasi pada peranti ini
    Route::middleware(['nostore', 'throttle:30,1'])->group(function () {
        Route::get('/notifikasi', [PushController::class, 'key'])->name('push');
        Route::post('/notifikasi', [PushController::class, 'store']);
        Route::post('/notifikasi/padam', [PushController::class, 'destroy'])->name('push.delete');
        Route::post('/notifikasi/uji', [PushController::class, 'test'])->name('push.test');
    });
});

// ===== Ibu bapa =====
Route::middleware(['auth', 'role:parent'])->prefix('ibubapa')->name('parent.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('/kebun', [DashboardController::class, 'garden'])->name('garden');

    Route::get('/anak', [ChildrenController::class, 'index'])->name('children');
    Route::get('/anak/baru', [ChildrenController::class, 'create'])->name('children.create');
    Route::post('/anak/baru', [ChildrenController::class, 'store']);
    Route::get('/anak/{child}', [ChildrenController::class, 'show'])->whereNumber('child')->name('children.show');
    Route::get('/anak/{child}/edit', [ChildrenController::class, 'edit'])->whereNumber('child')->name('children.edit');
    Route::post('/anak/{child}/edit', [ChildrenController::class, 'update'])->whereNumber('child');
    Route::post('/anak/{child}/paparan', [ChildrenController::class, 'view'])->whereNumber('child')->name('children.view');
    Route::post('/anak/paparan/tamat', [ChildrenController::class, 'stopView'])->name('children.view.stop');
    Route::post('/anak/{child}/rekod', [ChildrenController::class, 'record'])->whereNumber('child')->name('children.record');
    Route::post('/anak/{child}/uzur', [ChildrenController::class, 'excuse'])->whereNumber('child')->name('children.excuse');
    Route::get('/anak/{child}/amalan', [ChildrenController::class, 'assignments'])->whereNumber('child')->name('children.assignments');
    Route::post('/anak/{child}/amalan', [ChildrenController::class, 'saveAssignments'])->whereNumber('child');

    Route::middleware('nostore')->group(function () {
        Route::get('/anak/{child}/profil', [ChildrenController::class, 'about'])->whereNumber('child')->name('children.about');
        Route::get('/anak/{child}/perasaan', [ChildrenController::class, 'feelings'])->whereNumber('child')->name('children.feelings');
        Route::post('/anak/{child}/perasaan/{feeling}', [ChildrenController::class, 'replyFeeling'])->whereNumber(['child', 'feeling'])->name('children.feelings.reply');
        Route::get('/anak/{child}/jurnal', [ChildrenController::class, 'journal'])->whereNumber('child')->name('children.journal');
        Route::get('/anak/{child}/muhasabah', [MessageController::class, 'reflections'])->whereNumber('child')->name('children.reflections');
        Route::post('/anak/{child}/muhasabah/{reflection}', [MessageController::class, 'reply'])->whereNumber(['child', 'reflection'])->name('children.reflections.reply');
        Route::get('/laporan', [ReportController::class, 'index'])->name('reports');
        Route::get('/anak/{child}/laporan', [ReportController::class, 'show'])->whereNumber('child')->name('reports.show');
        Route::get('/anak/{child}/laporan/pdf', [ReportController::class, 'pdf'])->whereNumber('child')->middleware('throttle:30,1')->name('reports.pdf');
        Route::get('/anak/{child}/laporan/excel', [ReportController::class, 'excel'])->whereNumber('child')->middleware('throttle:30,1')->name('reports.excel');
        Route::get('/pesanan', [MessageController::class, 'index'])->name('messages');
        Route::post('/pesanan', [MessageController::class, 'store']);
        Route::post('/pesanan/{message}/padam', [MessageController::class, 'destroy'])->whereNumber('message')->name('messages.delete');
        Route::get('/anak/{child}/tumbesaran', [GrowthController::class, 'index'])->whereNumber('child')->name('children.growth');
        Route::post('/anak/{child}/tumbesaran', [GrowthController::class, 'store'])->whereNumber('child');
        Route::post('/anak/{child}/tumbesaran/{record}/padam', [GrowthController::class, 'destroy'])->whereNumber(['child', 'record'])->name('children.growth.delete');
        Route::get('/anak/{child}/baligh', [GrowthController::class, 'baligh'])->whereNumber('child')->name('children.baligh');
        Route::post('/anak/{child}/baligh', [GrowthController::class, 'saveBaligh'])->whereNumber('child');
        Route::post('/anak/{child}/baligh/padam', [GrowthController::class, 'clearBaligh'])->whereNumber('child')->name('children.baligh.clear');
        Route::get('/gambar/{log}', [ChildrenController::class, 'photo'])->whereNumber('log')->name('photo');
        Route::post('/gambar/{log}/padam', [ChildrenController::class, 'deletePhoto'])->whereNumber('log')->name('photo.delete');
    });

    // Mod Asrama: tempoh, borang bercetak, imbasan dan isian
    Route::middleware('nostore')->group(function () {
        Route::get('/asrama', [BoardingPeriodController::class, 'index'])->name('boarding');
        Route::get('/asrama/baru', [BoardingPeriodController::class, 'create'])->name('boarding.create');
        Route::post('/asrama/baru', [BoardingPeriodController::class, 'store']);
        Route::get('/asrama/imbas', [BoardingController::class, 'scan'])->name('boarding.scan');
        Route::get('/asrama/kod/{code}', [BoardingController::class, 'lookup'])->where('code', '[A-Z0-9]{12}')->name('boarding.lookup');
        Route::get('/asrama/borang/{sheet}', [BoardingController::class, 'sheet'])->whereNumber('sheet')->name('boarding.sheet');
        Route::post('/asrama/borang/{sheet}', [BoardingController::class, 'save'])->whereNumber('sheet');
        Route::get('/asrama/{period}', [BoardingPeriodController::class, 'show'])->whereNumber('period')->name('boarding.show');
        Route::get('/asrama/{period}/edit', [BoardingPeriodController::class, 'edit'])->whereNumber('period')->name('boarding.edit');
        Route::post('/asrama/{period}/edit', [BoardingPeriodController::class, 'update'])->whereNumber('period');
        Route::post('/asrama/{period}/padam', [BoardingPeriodController::class, 'destroy'])->whereNumber('period')->name('boarding.delete');
        Route::get('/asrama/{period}/borang', [BoardingPeriodController::class, 'pdf'])->whereNumber('period')->middleware('throttle:30,1')->name('boarding.pdf');
        Route::get('/asrama/{period}/hafazan', [BoardingPeriodController::class, 'texts'])->whereNumber('period')->name('boarding.texts');
    });

    Route::get('/amalan', [ActivityController::class, 'index'])->name('activities');
    Route::get('/amalan/baru', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('/amalan/baru', [ActivityController::class, 'store']);
    Route::get('/amalan/{activity}/edit', [ActivityController::class, 'edit'])->whereNumber('activity')->name('activities.edit');
    Route::post('/amalan/{activity}/edit', [ActivityController::class, 'update'])->whereNumber('activity');
    Route::post('/amalan/{activity}/status', [ActivityController::class, 'toggle'])->whereNumber('activity')->name('activities.toggle');

    Route::get('/pengesahan', [ApprovalController::class, 'index'])->name('approvals');
    Route::post('/pengesahan', [ApprovalController::class, 'decide'])->name('approvals.decide');

    Route::get('/markah', [PointsController::class, 'index'])->name('points');
    Route::post('/markah', [PointsController::class, 'store']);
    Route::post('/markah/{tx}/batal', [PointsController::class, 'cancel'])->whereNumber('tx')->name('points.cancel');
    Route::post('/markah/{tx}/pulih', [RecoveryController::class, 'cancel'])->whereNumber('tx')->name('points.restore');
    Route::middleware('nostore')->group(function () {
        Route::get('/pemulihan', [RecoveryController::class, 'index'])->name('recovery');
        Route::get('/pemulihan/{tx}', [RecoveryController::class, 'show'])->whereNumber('tx')->name('recovery.show');
        Route::post('/pemulihan/{tx}', [RecoveryController::class, 'assign'])->whereNumber('tx')->name('recovery.assign');
        Route::post('/pemulihan/{tx}/semak', [RecoveryController::class, 'review'])->whereNumber('tx')->name('recovery.review');
    });

    Route::middleware('nostore')->group(function () {
        Route::get('/bacaan', [QuranController::class, 'index'])->name('quran');
        Route::get('/bacaan/baru', [QuranController::class, 'create'])->name('quran.create');
        Route::post('/bacaan/baru', [QuranController::class, 'store']);
        Route::get('/bacaan/petikan', [QuranController::class, 'preview'])->name('quran.preview');
        Route::post('/bacaan/tetapan', [QuranController::class, 'settings'])->name('quran.settings');
        Route::get('/bacaan/{task}', [QuranController::class, 'show'])->whereNumber('task')->name('quran.show');
        Route::post('/bacaan/{task}', [QuranController::class, 'review'])->whereNumber('task')->name('quran.review');
        Route::post('/bacaan/{task}/batal', [QuranController::class, 'reopen'])->whereNumber('task')->name('quran.reopen');
        Route::post('/bacaan/{task}/padam', [QuranController::class, 'destroy'])->whereNumber('task')->name('quran.delete');
        Route::get('/bacaan/{task}/rakaman', [QuranController::class, 'audio'])->whereNumber('task')->name('quran.audio');
        Route::post('/bacaan/{task}/rakaman/simpan', [QuranController::class, 'keep'])->whereNumber('task')->name('quran.keep');
        Route::post('/bacaan/{task}/rakaman/padam', [QuranController::class, 'deleteAudio'])->whereNumber('task')->name('quran.audio.delete');
    });

    Route::middleware('nostore')->group(function () {
        Route::get('/hadith', [HadithController::class, 'index'])->name('hadith');
        Route::get('/hadith/koleksi', [HadithController::class, 'library'])->name('hadith.library');
        Route::get('/hadith/koleksi/baru', [HadithController::class, 'create'])->name('hadith.create');
        Route::post('/hadith/koleksi/baru', [HadithController::class, 'save']);
        Route::get('/hadith/koleksi/{hadith}', [HadithController::class, 'edit'])->whereNumber('hadith')->name('hadith.edit');
        Route::post('/hadith/koleksi/{hadith}', [HadithController::class, 'save'])->whereNumber('hadith');
        Route::post('/hadith/koleksi/{hadith}/arkib', [HadithController::class, 'archive'])->whereNumber('hadith')->name('hadith.archive');
        Route::get('/hadith/beri', [HadithController::class, 'assignForm'])->name('hadith.assign');
        Route::post('/hadith/beri', [HadithController::class, 'assign']);
        Route::get('/hadith/{task}', [HadithController::class, 'show'])->whereNumber('task')->name('hadith.show');
        Route::post('/hadith/{task}/henti', [HadithController::class, 'stop'])->whereNumber('task')->name('hadith.stop');
        Route::post('/hadith/{task}/padam', [HadithController::class, 'destroy'])->whereNumber('task')->name('hadith.delete');
        Route::post('/hadith/peringkat/{step}', [HadithController::class, 'review'])->whereNumber('step')->name('hadith.review');
        Route::post('/hadith/peringkat/{step}/batal', [HadithController::class, 'reopen'])->whereNumber('step')->name('hadith.reopen');
        Route::get('/hadith/peringkat/{step}/rakaman', [HadithController::class, 'audio'])->whereNumber('step')->name('hadith.audio');
        Route::post('/hadith/peringkat/{step}/rakaman/simpan', [HadithController::class, 'keep'])->whereNumber('step')->name('hadith.keep');
        Route::post('/hadith/peringkat/{step}/rakaman/padam', [HadithController::class, 'deleteAudio'])->whereNumber('step')->name('hadith.audio.delete');
    });

    Route::get('/ganjaran', [RewardController::class, 'index'])->name('rewards');
    Route::get('/ganjaran/baru', [RewardController::class, 'create'])->name('rewards.create');
    Route::post('/ganjaran/baru', [RewardController::class, 'store']);
    Route::get('/ganjaran/{goal}/edit', [RewardController::class, 'edit'])->whereNumber('goal')->name('rewards.edit');
    Route::post('/ganjaran/{goal}/edit', [RewardController::class, 'update'])->whereNumber('goal');
    Route::post('/ganjaran/{goal}/henti', [RewardController::class, 'stop'])->whereNumber('goal')->name('rewards.stop');
    Route::post('/ganjaran/{goal}/padam', [RewardController::class, 'destroy'])->whereNumber('goal')->name('rewards.delete');
    Route::post('/ganjaran/{goal}/serah', [RewardController::class, 'give'])->whereNumber('goal')->name('rewards.give');
    Route::post('/ganjaran/serahan/{award}/batal', [RewardController::class, 'ungive'])->whereNumber('award')->name('rewards.ungive');

    Route::middleware('nostore')->group(function () {
        Route::get('/kedai', [ShopController::class, 'index'])->name('shop');
        Route::get('/kedai/baru', [ShopController::class, 'create'])->name('shop.create');
        Route::post('/kedai/baru', [ShopController::class, 'store']);
        Route::get('/kedai/permainan', [GameController::class, 'index'])->name('games');
        Route::post('/kedai/permainan', [GameController::class, 'save']);
        Route::get('/kedai/permainan/cuba/{game}', [GameController::class, 'tryOut'])->name('games.try');
        Route::post('/kedai/permainan/sesi/{session}/batal', [GameController::class, 'refund'])->whereNumber('session')->name('games.refund');
        Route::get('/bersama', [PlayController::class, 'index'])->name('play');
        Route::post('/bersama', [PlayController::class, 'create'])->middleware('throttle:20,1');
        Route::post('/bersama/senarai', [PlayController::class, 'rooms'])->name('play.rooms');
        Route::post('/bersama/cuba', [PlayController::class, 'trial'])->middleware('throttle:20,1')->name('play.trial');
        Route::post('/bersama/buka', [PlayController::class, 'games'])->name('play.games');
        Route::get('/bersama/masa', [PlayController::class, 'gifts'])->name('playtime');
        Route::post('/bersama/masa', [PlayController::class, 'give'])->middleware('throttle:20,1');
        Route::post('/bersama/masa/{gift}/batal', [PlayController::class, 'cancelGift'])->whereNumber('gift')->name('playtime.cancel');
        Route::get('/bersama/{room}', [PlayController::class, 'room'])->whereNumber('room')->name('play.room');
        Route::post('/bersama/{room}', [PlayController::class, 'act'])->whereNumber('room');
        Route::post('/bersama/{room}/sertai', [PlayController::class, 'join'])->whereNumber('room')->middleware('throttle:20,1')->name('play.join');
        Route::post('/bersama/{room}/kongsi', [PlayController::class, 'share'])->whereNumber('room')->middleware('throttle:20,1')->name('play.share');
        Route::get('/kedai/bersama', [TogetherController::class, 'index'])->name('together');
        Route::post('/kedai/bersama', [TogetherController::class, 'save']);
        Route::get('/kedai/bersama/soalan', [QuizController::class, 'index'])->name('quiz');
        Route::post('/kedai/bersama/soalan', [QuizController::class, 'bulk']);
        Route::post('/kedai/bersama/sirah', [QuizController::class, 'sirah'])->name('quiz.sirah');
        Route::get('/kedai/bersama/soalan/baru', [QuizController::class, 'create'])->name('quiz.create');
        Route::post('/kedai/bersama/soalan/baru', [QuizController::class, 'store']);
        Route::get('/kedai/bersama/soalan/import', [QuizController::class, 'importForm'])->name('quiz.import');
        Route::post('/kedai/bersama/soalan/import', [QuizController::class, 'preview']);
        Route::post('/kedai/bersama/soalan/import/simpan', [QuizController::class, 'import'])->name('quiz.import.save');
        Route::get('/kedai/bersama/soalan/contoh/{format}', [QuizController::class, 'sample'])->whereIn('format', ['aiken', 'gift', 'xlsx'])->name('quiz.sample');
        Route::get('/kedai/bersama/soalan/eksport', [QuizController::class, 'export'])->name('quiz.export');
        Route::get('/kedai/bersama/soalan/{question}', [QuizController::class, 'edit'])->whereNumber('question')->name('quiz.edit');
        Route::post('/kedai/bersama/soalan/{question}', [QuizController::class, 'update'])->whereNumber('question');
        Route::post('/kedai/bersama/soalan/{question}/padam', [QuizController::class, 'destroy'])->whereNumber('question')->name('quiz.delete');
        Route::get('/kedai/{item}/edit', [ShopController::class, 'edit'])->whereNumber('item')->name('shop.edit');
        Route::post('/kedai/{item}/edit', [ShopController::class, 'update'])->whereNumber('item');
        Route::post('/kedai/{item}/papar', [ShopController::class, 'toggle'])->whereNumber('item')->name('shop.toggle');
        Route::post('/kedai/{item}/padam', [ShopController::class, 'destroy'])->whereNumber('item')->name('shop.delete');
        Route::post('/kedai/permohonan/{req}', [ShopController::class, 'decide'])->whereNumber('req')->name('shop.decide');
        Route::post('/kedai/permohonan/{req}/serah', [ShopController::class, 'give'])->whereNumber('req')->name('shop.give');
        Route::post('/kedai/permohonan/{req}/batal', [ShopController::class, 'refund'])->whereNumber('req')->name('shop.refund');
    });

    Route::middleware('nostore')->group(function () {
        Route::get('/misi', [MissionController::class, 'index'])->name('missions');
        Route::get('/misi/baru', [MissionController::class, 'create'])->name('missions.create');
        Route::post('/misi/baru', [MissionController::class, 'store']);
        Route::get('/misi/{mission}/edit', [MissionController::class, 'edit'])->whereNumber('mission')->name('missions.edit');
        Route::post('/misi/{mission}/edit', [MissionController::class, 'update'])->whereNumber('mission');
        Route::post('/misi/{mission}/henti', [MissionController::class, 'stop'])->whereNumber('mission')->name('missions.stop');
        Route::post('/misi/{mission}/padam', [MissionController::class, 'destroy'])->whereNumber('mission')->name('missions.delete');
        Route::post('/misi/{mission}/sahkan', [MissionController::class, 'confirm'])->whereNumber('mission')->name('missions.confirm');
        Route::post('/misi/{mission}/batal', [MissionController::class, 'unconfirm'])->whereNumber('mission')->name('missions.unconfirm');
        Route::get('/misi/{mission}/anak/{child}', [MissionController::class, 'show'])->whereNumber(['mission', 'child'])->name('missions.show');
        Route::post('/misi/{mission}/anak/{child}', [MissionController::class, 'tick'])->whereNumber(['mission', 'child']);
    });

    Route::middleware('nostore')->group(function () {
        Route::get('/lencana', [BadgeController::class, 'index'])->name('badges');
        Route::get('/lencana/beri', [BadgeController::class, 'create'])->name('badges.give');
        Route::post('/lencana/beri', [BadgeController::class, 'give']);
        Route::get('/anak/{child}/lencana/{code}', [BadgeController::class, 'show'])->whereNumber('child')->where('code', '[a-z0-9_]+')->name('badges.show');
        Route::post('/anak/{child}/lencana/{code}', [BadgeController::class, 'change'])->whereNumber('child')->where('code', '[a-z0-9_]+');
        Route::post('/anak/{child}/lencana/{code}/batal', [BadgeController::class, 'undo'])->whereNumber('child')->where('code', '[a-z0-9_]+')->name('badges.undo');
    });
    Route::get('/lencana/sendiri', [BadgeController::class, 'custom'])->name('badges.custom');
    Route::post('/lencana/sendiri', [BadgeController::class, 'saveCustom']);
    Route::get('/lencana/sendiri/{badge}', [BadgeController::class, 'custom'])->whereNumber('badge')->name('badges.custom.edit');
    Route::post('/lencana/sendiri/{badge}', [BadgeController::class, 'saveCustom'])->whereNumber('badge');
    Route::post('/lencana/sendiri/{badge}/padam', [BadgeController::class, 'removeCustom'])->whereNumber('badge')->name('badges.custom.remove');
    Route::post('/lencana/sendiri/{badge}/papar', [BadgeController::class, 'restoreCustom'])->whereNumber('badge')->name('badges.custom.restore');

    Route::get('/tetapan', [SettingsController::class, 'index'])->name('settings');
    Route::post('/tetapan/keluarga', [SettingsController::class, 'family'])->name('settings.family');
    Route::post('/tetapan/peringatan', [SettingsController::class, 'reminders'])->name('settings.reminders');
    Route::post('/tetapan/kod', [SettingsController::class, 'code'])->middleware('throttle:10,1')->name('settings.code');
    Route::post('/tetapan/domain', [SettingsController::class, 'domains'])->name('settings.domains');
    Route::post('/tetapan/ibubapa', [SettingsController::class, 'addParent'])->name('settings.parent');
    Route::post('/tetapan/akaun', [SettingsController::class, 'account'])->name('settings.account');
});

// ===== App Ghiras Anak: pintu masuk dalam skop /anak/ (PWA khas anak) =====
Route::get('/anak/masuk', [AuthController::class, 'kidsEntry'])->name('kids.entry');
Route::post('/anak/masuk', [AuthController::class, 'kidsLogin'])->middleware('throttle:20,1');
Route::post('/anak/masuk/kod', [AuthController::class, 'kidsCode'])->middleware('throttle:20,1')->name('kids.code');

// Skrin rekod tanpa internet: rangka kosong yang disimpan oleh sw.js; isinya datang daripada telefon itu sendiri
Route::view('/anak/luar-talian', 'kids.offline')->name('kids.offline');

// ===== Anak =====
Route::middleware(['auth', 'role:child'])->prefix('anak')->name('child.')->group(function () {
    Route::get('/', [ChildController::class, 'home'])->name('home');
    Route::get('/amalan', [ChildController::class, 'activities'])->name('activities');
    Route::post('/rekod', [ChildController::class, 'record'])->name('record');
    Route::get('/segerak', [ChildController::class, 'sync'])->middleware('nostore')->name('sync');
    Route::get('/ganjaran', [ChildController::class, 'rewards'])->name('rewards');
    Route::get('/kebun', [ChildController::class, 'garden'])->name('garden');
    Route::get('/kebun/keluarga', [ChildController::class, 'familyGarden'])->name('garden.family');
    Route::get('/saya', [ChildController::class, 'me'])->name('me');
    Route::post('/saya', [ChildController::class, 'updateMe']);
    Route::post('/pin', [ChildController::class, 'changePin'])->middleware('throttle:20,1')->name('pin');

    Route::middleware('nostore')->group(function () {
        Route::get('/amalan/{activity}', [ChildController::class, 'entry'])->whereNumber('activity')->name('entry');
        Route::post('/amalan/{activity}', [ChildController::class, 'saveEntry'])->whereNumber('activity');
        Route::get('/gambar/{log}', [ChildController::class, 'photo'])->whereNumber('log')->name('photo');
        Route::get('/perasaan', [ChildController::class, 'feelings'])->name('feelings');
        Route::post('/perasaan', [ChildController::class, 'saveFeeling']);
        Route::get('/muhasabah', [ReflectionController::class, 'index'])->name('reflections');
        Route::post('/muhasabah', [ReflectionController::class, 'store']);
        Route::get('/prestasi', [ReflectionController::class, 'progress'])->name('progress');
        Route::get('/pesanan', [ReflectionController::class, 'messages'])->name('messages');
        Route::post('/pesanan/{message}', [ReflectionController::class, 'react'])->whereNumber('message')->name('messages.react');
        Route::get('/profil', [ChildController::class, 'about'])->name('about');
        Route::post('/profil', [ChildController::class, 'saveAbout']);
        Route::get('/pemulihan', [ChildController::class, 'recoveries'])->name('recovery');
        Route::get('/pemulihan/{tx}', [ChildController::class, 'recovery'])->whereNumber('tx')->name('recovery.show');
        Route::post('/pemulihan/{tx}', [ChildController::class, 'submitRecovery'])->whereNumber('tx');
        Route::get('/bacaan', [ChildQuranController::class, 'index'])->name('quran');
        Route::get('/bacaan/{task}', [ChildQuranController::class, 'show'])->whereNumber('task')->name('quran.show');
        Route::post('/bacaan/{task}', [ChildQuranController::class, 'submit'])->whereNumber('task')->middleware('throttle:30,1');
        Route::get('/bacaan/{task}/rakaman', [ChildQuranController::class, 'audio'])->whereNumber('task')->name('quran.audio');
        Route::get('/hadith', [ChildHadithController::class, 'index'])->name('hadith');
        Route::get('/hadith/{task}', [ChildHadithController::class, 'show'])->whereNumber('task')->name('hadith.show');
        Route::post('/hadith/peringkat/{step}', [ChildHadithController::class, 'submit'])->whereNumber('step')->middleware('throttle:30,1')->name('hadith.submit');
        Route::get('/hadith/peringkat/{step}/rakaman', [ChildHadithController::class, 'audio'])->whereNumber('step')->name('hadith.audio');
        Route::get('/asrama', [BoardingController::class, 'index'])->name('boarding');
        Route::get('/asrama/imbas', [BoardingController::class, 'scan'])->name('boarding.scan');
        Route::get('/asrama/kod/{code}', [BoardingController::class, 'lookup'])->where('code', '[A-Z0-9]{12}')->name('boarding.lookup');
        Route::get('/asrama/borang/{sheet}', [BoardingController::class, 'sheet'])->whereNumber('sheet')->name('boarding.sheet');
        Route::post('/asrama/borang/{sheet}', [BoardingController::class, 'save'])->whereNumber('sheet');
        Route::get('/kedai', [ChildController::class, 'shop'])->name('shop');
        Route::post('/kedai', [ChildController::class, 'requestReward']);
        Route::post('/kedai/{req}/tarik', [ChildController::class, 'withdrawReward'])->whereNumber('req')->name('shop.withdraw');
        Route::get('/permainan', [ChildGameController::class, 'index'])->name('games');
        Route::post('/permainan', [ChildGameController::class, 'buy'])->middleware('throttle:20,1');
        Route::post('/permainan/masa', [ChildGameController::class, 'clock'])->name('games.clock');
        Route::get('/permainan/{game}', [ChildGameController::class, 'play'])->name('games.play');
        Route::get('/bersama', [ChildTogetherController::class, 'index'])->name('together');
        Route::post('/bersama', [ChildTogetherController::class, 'create'])->middleware('throttle:20,1');
        Route::post('/bersama/senarai', [ChildTogetherController::class, 'rooms'])->name('together.rooms');
        Route::get('/bersama/{room}', [ChildTogetherController::class, 'room'])->whereNumber('room')->name('together.room');
        Route::post('/bersama/{room}', [ChildTogetherController::class, 'act'])->whereNumber('room');
        Route::post('/bersama/{room}/panggil', [ChildTogetherController::class, 'call'])->whereNumber('room')->middleware('throttle:10,1')->name('together.call');
        Route::post('/bersama/{room}/sertai', [ChildTogetherController::class, 'join'])->whereNumber('room')->middleware('throttle:20,1')->name('together.join');
        Route::post('/bersama/{room}/kongsi', [ChildTogetherController::class, 'share'])->whereNumber('room')->middleware('throttle:20,1')->name('together.share');
        Route::get('/misi', [ChildController::class, 'missions'])->name('missions');
        Route::post('/misi', [ChildController::class, 'tickMission']);
        Route::get('/lencana', [ChildController::class, 'badges'])->name('badges');
        Route::get('/jurnal', [ChildController::class, 'journal'])->name('journal');
        Route::get('/tumbesaran', [GrowthController::class, 'index'])->name('growth');
        Route::post('/tumbesaran', [GrowthController::class, 'store']);
        Route::post('/tumbesaran/{record}/padam', [GrowthController::class, 'destroy'])->whereNumber('record')->name('growth.delete');
        Route::get('/catatan-peribadi', [GrowthController::class, 'baligh'])->name('baligh');
        Route::post('/catatan-peribadi', [GrowthController::class, 'saveBaligh']);
        Route::post('/catatan-peribadi/padam', [GrowthController::class, 'clearBaligh'])->name('baligh.clear');
    });
});

// ===== Pentadbir sistem =====
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('home');
    Route::post('/keluarga', [AdminController::class, 'createFamily'])->name('family.create');
    Route::post('/keluarga-saya', [AdminController::class, 'enterFamily'])->name('family.enter');
    Route::post('/keluarga/{family}/status', [AdminController::class, 'toggleFamily'])->whereNumber('family')->name('family.toggle');
    Route::post('/pengguna/{user}/kata-laluan', [AdminController::class, 'resetPassword'])->whereNumber('user')->name('password.reset');
    Route::get('/templat', [AdminController::class, 'templates'])->name('templates');
    Route::post('/templat', [AdminController::class, 'saveTemplate'])->name('templates.save');
    Route::post('/tetapan', [AdminController::class, 'settings'])->name('settings');
    Route::get('/kemaskini', [AdminController::class, 'maintenance'])->name('maintenance');
    Route::post('/kemaskini', [AdminController::class, 'runMaintenance']);
    Route::post('/terjemahan', [AdminController::class, 'translation'])->middleware('throttle:6,1')->name('translation');
});
