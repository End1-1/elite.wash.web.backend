<?php
# © 2025 , Kudryashov Vasili
# Created: 2025-05-25 18:37:09
# Last Modified: 2025-05-25 18:37:17

require_once __DIR__ . "/db.php";
abstract class Auth extends Db
{
    public function __construct()
    {
        parent::__construct();
    }

    public function auth($bearerToken) {
        if (empty($bearerToken)) {
            return false;
        }
        $token = $this->select(
            "SELECT * FROM users_tokens WHERE f_id = ? AND f_state = 1",
            "s",
            [$bearerToken]
        )->fetch_assoc();
        if(empty($token)) {
            return false;
        }
        return true;
    }
   
}