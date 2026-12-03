<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\UserDisplay;
use App\Helpers\View;
use App\Middleware\AuthMiddleware;
use App\Repositories\OrderArchiveRepository;
use App\Repositories\UserRepository;

/**
 * Bestellverlauf: Sichern darf jeder, der bestellt; lesen nur Stammdaten + Admin.
 */
final class OrderArchiveController
{
    public function index(): void
    {
        AuthMiddleware::requireEditor();
        View::layout('layout', 'pages/order/history', [
            'title' => 'Bestellverlauf',
            'csrf' => Csrf::token(),
            'rounds' => (new OrderArchiveRepository())->listRounds(),
            'keep_days' => OrderArchiveRepository::KEEP_DAYS,
        ]);
    }

    /** POST /api/order/archive {round_uid, target_date, status: draft|mailto|sent, blocks: [...]} */
    public function save(): void
    {
        AuthMiddleware::requireAuth();
        $data = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($data)) {
            Response::jsonError('Ungültiger JSON-Body.', 400);
        }
        if (!Csrf::validate($data['_csrf'] ?? null)) {
            Response::jsonError('CSRF ungültig.', 403);
        }
        $input = OrderArchiveRepository::normalizeInput($data);
        if (is_string($input)) {
            Response::jsonError($input, 422);
        }
        [$round, $blocks] = $input;
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $round['user_id'] = $userId > 0 ? $userId : null;
        $round['user_name'] = UserDisplay::mailName((new UserRepository())->findById($userId));

        Response::jsonOk(['saved' => (new OrderArchiveRepository())->save($round, $blocks)]);
    }
}
