<?php
class HomeController
{
    public static function index(): void
    {
        $count = (int) db()->query("SELECT COUNT(*) FROM medicines WHERE is_active=1 AND COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id=medicines.id),0)>0")->fetchColumn();
        render_view('home', 'Accueil', ['medicineCount' => $count]);
    }
}
