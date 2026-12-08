<?php
// specific files (mostly for Movie and Voice notes) get moved to the front, so it loads in quicker.
return function (PDO $db) {
    set_time_limit(0);

    $placeholders = implode(',', array_fill(0, count(faststartTypes), '?'));
    $query = $db->prepare("SELECT user_id, stored_name FROM media WHERE mime IN ($placeholders)");
    $query->execute(faststartTypes);

    foreach ($query->fetchAll() as $row) {
        faststart(mediaPath($row));
    }
};
