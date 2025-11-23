<?php
# © 2025 , Kudryashov Vasili
# Created: 2025-05-25 18:37:09
# Last Modified: 2025-05-25 18:37:17

require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/functions/uuid.php";

class Login extends Auth
{
    public function __construct()
    {
        parent::__construct();
    }

    public function auth($bearerToken)
    {
        return true;
    }

    public function login($params)
    {

    }

    public function pin($params)
    {
        validateParams($params, ["pin"]);
        $user = $this->select("SELECT * FROM users WHERE f_altpassword = md5(?) and f_state=1 ", "s", [$params->pin])->fetch_assoc();
        if (empty($user)) {
            dieWithCode("Invalid PIN", 401);
        }
        $uuid = uuid_v4();
        $this->insert("users_tokens", [
            "f_id" => $uuid,
            "f_state" => 1,
            "f_user" => $user["f_id"],
            "f_login" => date("Y-m-d H:i:s")
        ]);
        unset($user["f_password"]);
        unset($user["f_altpassword"]);
        $user["f_token"] = $uuid;
        $this->result["user"] = $user;
        $this->echoResult();
    }
}