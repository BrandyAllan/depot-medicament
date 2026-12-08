<?php
require_once __DIR__ . '/controllers/HomeController.php';
require_once __DIR__ . '/controllers/CatalogController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/MedicineController.php';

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

Flight::map('notFound', function () { http_response_code(404); render_view('errors/not-found', 'Page introuvable'); });
