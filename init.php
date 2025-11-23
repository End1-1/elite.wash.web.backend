<?php
# © 2025 , Kudryashov Vasili
# Created: 2025-05-29 02:19:30
# Last Modified: 2025-08-16 16:15:15

require_once __DIR__ . "/auth.php";

class Init extends Auth {

    public function get($params) {
      $this->result["cars"] = $this->select("select f_id, f_model from d_car_model where f_id>0 order by 1")->fetch_all(MYSQLI_ASSOC);

      $sql = <<<EOD
      SELECT * FROM r_dish_type
      WHERE f_id IN (SELECT f_type FROM r_dish WHERE f_id IN 
      (SELECT f_dish FROM r_menu WHERE f_state=1))
      and f_active=1 and (f_part=1 or f_part=4) 
      order by f_queue
      EOD;
      $this->result["groups"] = $this->select($sql,"",[])->fetch_all(MYSQLI_ASSOC);

      $sql = <<<EOD
      SELECT d.f_id, d.f_type, d.f_en, m.f_price, m.f_store
      FROM r_menu m
      INNER join r_dish d ON d.f_id=m.f_dish
      INNER JOIN r_dish_type dt ON dt.f_id=d.f_type 
      WHERE m.f_state=1 AND (dt.f_part=1 or dt.f_part=4) AND f_store>0
      order by d.f_queue
      EOD;
      $this->result["dishes"] = $this->select($sql,"",[])->fetch_all(MYSQLI_ASSOC);

      $sql = <<<EOD
      select f_branch from r_hall where f_id=?
      EOD;
      $this->result["branch"] = $this->select($sql, "i", [$params->hall_id])->fetch_assoc()["f_branch"];  
      $this->echoResult();
    }


}