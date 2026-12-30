<?php
declare(strict_types=1);

// Only account names identify records. Public display names are not unique.
function player_repair_plan(PDO $pdo, string $previous, string $current, bool $lock = false): array
{
    foreach ([$previous, $current] as $name) {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/D', $name)) {
            throw new DomainException('Indique deux pseudos de compte valides, de 3 à 40 caractères.');
        }
    }

    $suffix = $lock ? ' FOR UPDATE' : '';
    $lookup = $pdo->prepare('SELECT id, username, display_name FROM users
        WHERE LOWER(username) IN (LOWER(?), LOWER(?))' . $suffix);
    $lookup->execute([$previous, $current]);
    $account = null;
    foreach ($lookup as $row) {
        if (strcasecmp($row['username'], $current) !== 0 || $account !== null) {
            throw new DomainException('Cet ancien pseudo appartient à un autre compte. Aucune fusion automatique.');
        }
        $account = $row;
    }
    if (!$account) {
        throw new DomainException('Compte introuvable. Utilise son identifiant actuel dans la gestion des utilisateurs.');
    }

    $id = (int) $account['id'];
    $login = $account['username'];
    $plan = [
        'id' => $id, 'login' => $login, 'previous' => $previous, 'current' => $current,
        'display_name' => $account['display_name'],
        'changes' => [],
    ];
    $seen = [];
    foreach (player_repair_fields() as $key => [$table, $field, $owner]) {
        $match = "BINARY LOWER(TRIM({$field})) IN (LOWER(?), LOWER(?))";
        $params = [$previous, $login];
        $columns = "id, {$field} AS label";
        if ($owner !== null) {
            $columns .= ", {$owner} AS owner_id";
            $match = "({$owner} = ? OR ({$owner} IS NULL AND {$match}))";
            array_unshift($params, $id);
        } else {
            $columns .= ', demon_id, list_key, run_type';
        }
        if ($table === 'submissions') {
            $match .= " AND type = 'completion'";
        }
        $query = $pdo->prepare("SELECT {$columns} FROM {$table} WHERE {$match} ORDER BY id" . $suffix);
        $query->execute($params);
        $plan['changes'][$key] = [];
        foreach ($query as $row) {
            if ($table === 'completions') {
                $slot = $row['demon_id'] . '/' . $row['list_key'] . '/' . $row['run_type'];
                if (isset($seen[$slot])) {
                    throw new DomainException("Les records #{$seen[$slot]} et #{$row['id']} concernent le même niveau et le même type de run. Vérifie-les dans Gestion des records avant de réessayer.");
                }
                $seen[$slot] = $row['id'];
            }
            if ($row['label'] !== $login || ($table === 'demons' && $row['owner_id'] === null)) {
                $plan['changes'][$key][] = $row;
            }
        }
    }
    return $plan;
}

function player_repair_fields(): array
{
    return [
        'records' => ['completions', 'player', null],
        'submissions' => ['submissions', 'player', 'submitted_by_user_id'],
        'verifications' => ['demons', 'verifier', 'verifier_user_id'],
        'publications' => ['demons', 'publisher', 'publisher_user_id'],
    ];
}

function player_repair_preview(PDO $pdo, string $previous, string $current): array
{
    $plan = player_repair_plan($pdo, $previous, $current);
    $plan['fingerprint'] = hash('sha256', serialize($plan));
    $plan['changes'] = array_map('count', $plan['changes']);
    return $plan;
}

function player_repair_apply(PDO $pdo, array $preview): void
{
    $pdo->beginTransaction();
    try {
        $plan = player_repair_plan($pdo, $preview['previous'], $preview['current'], true);
        if ($preview['fingerprint'] !== hash('sha256', serialize($plan))) {
            throw new DomainException('Les données ont changé. Relance l’aperçu avant de confirmer.');
        }
        $display = $plan['current'] === $plan['login'] ? null : $plan['current'];
        $pdo->prepare('UPDATE users SET display_name = ? WHERE id = ?')->execute([$display, $plan['id']]);
        foreach (player_repair_fields() as $key => [$table, $field, $owner]) {
            $set = "{$field} = ?";
            $params = [$plan['login']];
            // Link level credits, but never invent who originally submitted a run.
            if ($table === 'demons') {
                $set .= ", {$owner} = ?";
                $params[] = $plan['id'];
            }
            $update = $pdo->prepare("UPDATE {$table} SET {$set} WHERE id = ?");
            foreach ($plan['changes'][$key] as $row) {
                $update->execute([...$params, $row['id']]);
            }
        }
        demonlist_sync_user_points($pdo);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
