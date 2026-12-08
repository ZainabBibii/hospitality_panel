<?php

require "../../config/db.php";

echo json_encode([
  'users' => $db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
  'services' => $db->query("SELECT COUNT(*) FROM services")->fetchColumn()
]);

