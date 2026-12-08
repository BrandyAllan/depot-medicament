<?php
require_once __DIR__ . '/controllers/HomeController.php';
require_once __DIR__ . '/controllers/CatalogController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/OrderController.php';

Flight::route('GET /', ['HomeController', 'index']);
Flight::route('GET /medicaments', ['CatalogController', 'index']);
Flight::route('GET /medicaments/@id:[0-9]+', ['CatalogController', 'show']);

Flight::route('GET /connexion', ['AuthController', 'showLogin']);
Flight::route('POST /connexion', ['AuthController', 'login']);
Flight::route('POST /deconnexion', ['AuthController', 'logout']);

Flight::route('GET /ventes/nouvelle', ['OrderController', 'create']);
Flight::route('POST /ventes', ['OrderController', 'store']);
Flight::route('GET /ventes', ['OrderController', 'index']);
Flight::route('GET /ventes/@id:[0-9]+', ['OrderController', 'show']);


Flight::map('notFound', function () { http_response_code(404); render_view('errors/not-found', 'Page introuvable'); });
