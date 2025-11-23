<?php
# © 2025 , Kudryashov Vasili
# Created: 2025-05-25 13:31:11
# Last Modified: 2025-11-23 14:50:35

require_once __DIR__ . "/auth.php";

class Tables extends Auth
{

    public function get($params)
    {
        $sql = <<<EOD
        select t.f_id, t.f_name, coalesce(t.f_order,0) as f_order,
        coalesce(oc.f_govnumber, '') as f_govnumber, coalesce(m.f_model, '') as f_modelname,
        o.f_total
        from r_table t
        left join o_header o on o.f_table=t.f_id and o.f_state=1
        left join o_car oc on oc.f_order=o.f_id
        left join d_car_model m on m.f_id=oc.f_model
        where t.f_hall=? 
        order by f_queue
        EOD;
        $this->result["tables"] = $this->select($sql, "i", [$params->hall_id])->fetch_all(MYSQLI_ASSOC);
        $this->echoResult();
    }

    public function open($params)
    {
        $this->dbconnection->begin_transaction();
        $t = $this->select("select f_name, f_hall from r_table where f_id = ? for update", "s", [$params->table_id])->fetch_assoc();
        if (!empty($t["f_lockhost"])) {
            if ($t["f_lockhost"] !== $params->host) {
                dieWithCode(Translator::t("tableLocked") . $params->host);
            }
        }
        $this->update(
            "r_table",
            ["f_lockhost" => $params->host],
            //    ["f_lockhost" => $params->host, "f_locktime" => date("Y-m-d H:i:s")],
            $params->table_id
        );
        $orderid = $this->select("select f_id from o_header where f_table = ? and f_state = 1", "i", [$params->table_id])->fetch_assoc();
        $orderid = empty($orderid) ? 0 : $orderid["f_id"];;
        $this->result["table_name"] = $t["f_name"];
        $this->result["hall"] = $t["f_hall"];
        $this->result["action"] = "open";
        $this->result["order"] = $this->openorder($orderid);
        $this->dbconnection->commit();
        $this->echoResult();
    }

    public function unlock($params)
    {
        $this->update(
            "r_table",
            ["f_lockhost" => null, "f_locktime" => null],
            $params->table_id
        );
        $this->result["action"] = "unlock";
        $this->echoResult();
    }

    public function openorder($orderid)
    {
        $sql_header = <<<EOD
        select h.f_id, h.f_staff, h.f_comment, concat(u.f_firstName, ' ', u.f_lastName), h.f_print, 
        h.f_paymentMode, h.f_paymentModeComment, h.f_cityLedger, h.f_roomComment, h.f_dateOpen, 
        h.f_tax, h.f_recoverfrom, t.f_name as table_name, h.f_servicevalue, h.f_total, h.f_table,
        h.f_hall
        from o_header h 
        left join r_table t on t.f_id=h.f_table
        left join users u on u.f_id=h.f_staff 
        where h.f_id=?
        EOD;
        $sql_car = <<<EOD
        select c.f_govnumber, c.f_model as f_model_id, dh.f_name, dh.f_info, dh.f_id,
        cm.f_model as f_model_name
        from o_car c
        left join o_debt_holder dh on dh.f_id=c.f_costumer
        left join d_car_model cm on cm.f_id=c.f_model
        where c.f_order=?
        EOD;
        $sql_dishes = <<<EOD
        select d.f_id, dn.f_en as f_dishname, d.f_qty, d.f_qtyprint, d.f_price,
        d.f_state, d.f_row, d.f_total, d.f_store, d.f_dish, d.f_emark,
        d.f_svcvalue, d.f_svcamount
        from o_dish d
        left join r_dish dn on dn.f_id=d.f_dish
        where d.f_header=?
        EOD;
        $header = $this->select($sql_header, "i", [$orderid])->fetch_assoc();
        if (empty($header)) {
            return null;
        }
        $car = $this->select($sql_car, "i", [$orderid])->fetch_assoc();
        $dishes = $this->select($sql_dishes, "i", [$orderid])->fetch_all(MYSQLI_ASSOC);
        $result["table_name"] = $header["table_name"];
        $result["header"] = $header;
        $result["dishes"] = $dishes;
        $result["car"] = $car;
        return $result;
    }

    public function searchcustomer($params)
    {
        $sql = <<<EOD
        SELECT distinct(cm.f_model), c.f_govnumber, dh.f_name, dh.f_info, dh.f_id
        FROM o_car c
        inner join d_car_model cm ON cm.f_id=c.f_model
        LEFT JOIN o_debt_holder dh ON dh.f_id=c.f_costumer
        WHERE c.f_govnumber=?
        ORDER BY c.f_id
        EOD;
        $cars = $this->select($sql, "s", [$params->search])->fetch_all(MYSQLI_ASSOC);
        if (!empty($cars)) {
            $cars = end($cars);
        }
        $this->result["cars"] = $cars;
        $this->result["error"] = empty($cars) ? Translator::t("customerNotFound") : "";
        $this->result["action"] = "searchcustomer";
        $this->echoResult();
    }

    public function saveorder($params)
    {
        $this->dbconnection->begin_transaction();
        $branch = $this->select("select f_branch from r_hall where f_id = ?", "i", [$params->header->f_hall])->fetch_assoc();
        $branch = $branch["f_branch"];
        $branchStoreMap = $this->select("select f_store, f_alias from r_branch_storemap where f_branch =? ", "i", [$branch])->fetch_all(MYSQLI_ASSOC);
        $branchStoreMap = array_column($branchStoreMap, "f_alias", "f_store");

        if ($params->customer->f_id == 0) {
            $bcu["f_name"] = $params->customer->f_name;
            $bcu["f_info"] = $params->customer->f_info;
            $params->customer->f_id = $this->insert("o_debt_holder", $bcu);
        } else {
            $this->update("o_debt_holder", ["f_info" => $params->customer->f_info, "f_name" => $params->customer->f_name], $params->customer->f_id);
        }
        if ($params->header->f_id == 0) {
            $bv["f_state"] = 1;
            $bv["f_branch"] = $branch;
            $bv["f_hall"] = $params->header->f_hall;
            $bv["f_table"] = $params->header->f_table;
            $bv["f_staff"] = $params->header->f_staff;
            $bv["f_dateopen"] = date("Y-m-d H:i:s");
            $bv["f_datecash"] = date("Y-m-d");
            $bv["f_tax"] = 0;
            $bv["f_paymentmode"] = 1;
            $bv["f_hall"] = $params->header->f_hall;
            $bv["f_servicevalue"] = $params->header->f_servicevalue;
            $params->header->f_id = $this->insert("o_header", $bv);

            if (!empty($params->car)) {
                $bc["f_order"] = $params->header->f_id;
                $bc["f_model"] = $params->car->f_model;
                $bc["f_govnumber"] = $params->car->f_govnumber;
                $bc["f_costumer"] = $params->customer->f_id;
                $this->insert("o_car", $bc);
            }
        }

        $car = $this->select("select f_order, f_model, f_govnumber, f_costumer from o_car where f_order=?", "i", [$params->header->f_id])->fetch_assoc();
        if (empty($car)) {
            $bc["f_order"] = $params->header->f_id;
            $bc["f_model"] = 0;
            $bc["f_govnumber"] = '';
            $bc["f_costumer"] = $params->customer->f_id;
            $this->insert("o_car", $bc);
        }

        if (!empty($params->car)) {
            $bc["f_order"] = $params->header->f_id;
            $bc["f_model"] = $params->car->f_model;
            $bc["f_govnumber"] = $params->car->f_govnumber;
            $bc["f_costumer"] = $params->customer->f_id;
            $this->update("o_car", $bc, $params->header->f_id, "f_order");
        }

        foreach ($params->dishes as $dish) {
            if (in_array($dish->f_store, $branchStoreMap, true)) {
                $storeid = $dish->f_store;
            } else {
            $storeid = $branchStoreMap[$dish->f_store] ?? -1;
            }
            if ($storeid == -1) {
                $this->dbconnection->rollback();
                dieWithCode(Translator::t("storeNotFound {$dish->f_store} {$dish->f_dishname}"));
            }
            $bd["f_header"] = $params->header->f_id;
            $bd["f_state"] = $dish->f_state;
            $bd["f_qty"] = $dish->f_qty;
            $bd["f_qtyprint"] = $dish->f_qtyprint;
            $bd["f_price"] = $dish->f_price;
            $bd["f_total"] = $dish->f_total;
            $bd["f_totalusd"] = $dish->f_total;
            $bd["f_dish"] = $dish->f_dish;
            $bd["f_svcvalue"] = $dish->f_svcvalue;
            $bd["f_svcamount"] = $dish->f_svcamount;
            $bd["f_store"] = $storeid;
            $bd["f_complexid"] = 0;
            $bd["f_complex"] = 0;
            $bd["f_row"] = $dish->f_row;
            $bd["f_emark"] = $dish->f_emark;
            if ($dish->f_id == 0) {
                $dish->f_id = $this->insert("o_dish", $bd);
            } else {
                $this->update("o_dish", $bd, $dish->f_id);
            }
        }

        $t["f_order"] = $params->header->f_id;
        $this->update("r_table ", $t, $params->header->f_table);

        $total = $this->select("select coalesce(sum(f_qtyprint*f_price),0) as f_total from o_dish where f_header=? and f_state=1", "i", [$params->header->f_id])->fetch_assoc();
        $bh["f_total"] = $total["f_total"];
        $this->update("o_header", $bh, $params->header->f_id);

        $version = $this->select("select f_version from s_app where f_app='data' for update")->fetch_assoc();
        $vv["f_version"] = $version["f_version"] + 1;
        $this->update("s_app", $vv, "data", "f_app");
        $this->dbconnection->commit();

        $this->result["action"] = "open";
        $this->result["order"] = $this->openorder($params->header->f_id);
        $this->result["table_name"] = $this->result["order"]["table_name"];
        $this->echoResult();
    }
}
