<?php
require_once __DIR__ . '/../models/Plan.php';
require_once __DIR__ . '/../config/app.php';

class PlanController {
    public static function index() {
        try {
            Plan::disableByName('CÓDIGO INICIACIÓN');
            $plans = Plan::getAll();
            App::respond($plans);
        } catch (Exception $e) {
            App::respond(['error' => 'Error al obtener planes'], 500);
        }
    }
}
