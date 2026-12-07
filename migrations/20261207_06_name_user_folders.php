<?php
return function (PDO $db) {
    foreach ($db->query('SELECT id FROM users')->fetchAll() as $row) {
        userStorageDir($row['id']);
    }
};
