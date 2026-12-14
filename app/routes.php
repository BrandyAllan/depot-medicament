<?php
require_once __DIR__ . '/controllers/HomeController.php';
require_once __DIR__ . '/controllers/CatalogController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/SalesController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/models/UserModel.php';

Flight::route('GET /', ['HomeController', 'index']);
Flight::route('GET /medicaments', ['CatalogController', 'index']);
Flight::route('GET /medicaments/@id:[0-9]+', ['CatalogController', 'show']);

Flight::route('GET /connexion', ['AuthController', 'showLogin']);
Flight::route('POST /connexion', ['AuthController', 'login']);
Flight::route('POST /deconnexion', ['AuthController', 'logout']);

Flight::route('GET /gestion/medicaments', ['MedicineController', 'index']);
Flight::route('GET /gestion/medicaments/nouveau', ['MedicineController', 'createForm']);
Flight::route('POST /gestion/medicaments', ['MedicineController', 'store']);
Flight::route('GET /gestion/medicaments/@id:[0-9]+/modifier', ['MedicineController', 'editForm']);
Flight::route('POST /gestion/medicaments/@id:[0-9]+', ['MedicineController', 'update']);
Flight::route('POST /gestion/medicaments/@id:[0-9]+/supprimer', ['MedicineController', 'delete']);

Flight::route('GET /imports', ['ImportController', 'show']);
Flight::route('POST /imports', ['ImportController', 'store']);

Flight::route('GET /api/medicaments', ['SalesController', 'searchMedicines']);
Flight::route('GET /ventes/nouvelle', ['SalesController', 'create']);
Flight::route('POST /ventes', ['SalesController', 'store']);
Flight::route('GET /ventes', ['SalesController', 'index']);
Flight::route('GET /ventes/@id:[0-9]+', ['SalesController', 'show']);
Flight::route('POST /ventes/@id:[0-9]+/paiement', ['SalesController', 'receivePayment']);

Flight::route('GET /admin/dashboard', ['AdminController', 'dashboard']);

Flight::route('GET /admin/comptes', ['UserController', 'users']);
Flight::route('POST /admin/comptes', ['UserController', 'createUser']);
Flight::route(
    'POST /admin/comptes/@id:[0-9]+/role',
    ['UserController', 'updateRole']
);
Flight::route(
    'POST /admin/comptes/@id:[0-9]+/basculer',
    ['UserController', 'toggleUser']
);

Flight::route('GET /profil', ['UserController', 'show']);
Flight::route('POST /profil', ['UserController', 'update']);

Flight::route(
    'GET /mot-de-passe/oublie',
    ['AuthController', 'showForgotPassword']
);

Flight::route(
    'POST /mot-de-passe/oublie',
    ['AuthController', 'requestPasswordReset']
);

Flight::route(
    'GET /mot-de-passe/reinitialiser',
    ['AuthController', 'showResetPassword']
);

Flight::route(
    'POST /mot-de-passe/reinitialiser',
    ['AuthController', 'resetPassword']
);

Flight::route(
    'GET /verifier-e-mail',
    ['AuthController', 'verifyEmail']
);

Flight::route(
    'POST /verifier-e-mail/renvoyer',
    ['AuthController', 'requestEmailVerification']
);

Flight::map('notFound', function () { http_response_code(404); render_view('errors/not-found', 'Page introuvable'); });
