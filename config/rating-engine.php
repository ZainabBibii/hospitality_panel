<?php
function calculateServiceRating($service_id, $db)
{

    $scores = $db->prepare("
        SELECT s.score, r.max_score, r.weight
        FROM service_scores s
        JOIN classification_rules r ON r.id = s.rule_id
        WHERE s.service_id = :sid AND r.status = 1
    ");
    $scores->execute(['sid' => $service_id]);

    $total = 0;
    $max = 0;

    while ($row = $scores->fetch(PDO::FETCH_ASSOC)) {
        $total += ($row['score'] * $row['weight']);
        $max += ($row['max_score'] * $row['weight']);
    }

    if ($max == 0)
        return 0;

    $rating = round(($total / $max) * 5);

    $db->prepare("
        INSERT INTO rating_calculations (service_id, total_score, max_possible, final_rating)
        VALUES (:sid, :t, :m, :r)
    ")->execute([
                'sid' => $service_id,
                't' => $total,
                'm' => $max,
                'r' => $rating
            ]);

    $db->prepare("UPDATE services SET rating=:r WHERE id=:sid")
        ->execute(['r' => $rating, 'sid' => $service_id]);

    $db->prepare("
    INSERT INTO rating_history_logs
    (service_id, rating, source)
    VALUES (:sid, :r, 'auto')
    ")->execute([
                'sid' => $service_id,
                'r' => $rating
            ]);


    return $rating;
}
