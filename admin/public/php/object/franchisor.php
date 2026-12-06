<?php

/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Franchisor
{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db)
    {
        $this->conn = $db;
    }

    function getSalesOrder($beginDate, $endDate)
    {
        $query = "SELECT so.outlet_id, CONCAT('RollRock - ',Upper(o.name)) as name, code, total_bill, shipping_date
                    FROM sales_order so, outlet o where payment_status = 'finished' and so.outlet_id = o.id
                    and ordered_at >= '" . $beginDate . "' and ordered_at <= '" . $endDate . "'";
        $query .= " order by name asc, code desc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getPurchaseOrder($beginDate, $endDate)
    {
        $query = "select supplier_id, supplier_name as name, code, total_bill, eta_date
                  from purchase_order
                  where ordered_at >= '" . $beginDate . "' and ordered_at <= '" . $endDate . "'
                  and document_status = 'finished'
                  order by code asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getSalesReturn($beginDate, $endDate)
    {
        $query = "select so.outlet_id, CONCAT('REFUND - ',Upper(so.code)) as code, CONCAT(CONCAT(o.name, ' - '), sr.code) as name, (sr.total*-1) as total_bill, sr.shipping_date
                FROM sales_order so, outlet o, sales_return sr where
                so.order_status = 'finished' and so.outlet_id = o.id and so.id = sr.sales_order_id
                and so.ordered_at >= '" . $beginDate . "' and so.ordered_at <= '" . $endDate . "'
                order by sr.shipping_date asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getPurchaseOrderTanbar($beginDate, $endDate)
    {
        $query = "select supplier_id, supplier_name as name, code, total_bill, eta_date
                  from purchase_order
                  where ordered_at >= '" . $beginDate . "' and ordered_at <= '" . $endDate . "'
                  and document_status = 'finished' and supplier_id = 9
                  order by code asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getSalesData($outletId, $date)
    {
        $query = "SELECT so.id, so.code, so.total_bill as amount, COALESCE(so.discount_value, 0) as discount,
                    so.ppn_value as tax, so.service_charges_value as sc,
                    so.total_charges as total_bill, COALESCE(pm.sync_id, 1) as sync_id, so.ordered_at FROM
                    rollrock_franchisee.sales_order so
                    LEFT JOIN rollrock_franchisee.sales_payment_method pm on so.payment_method_id = pm.id
                    LEFT JOIN rollrock_franchisee.sales_session ss on ss.id = so.session_id
                    LEFT JOIN rollrock_franchisee.outlet o on ss.outlet_id = o.id
                    WHERE so.ordered_at LIKE '" . $date . "%' AND
                    o.ref_id = " . $outletId . "
                    and so.status = 'completed'
                    order by so.ordered_at asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getStockSales($outletId, $beginDate, $endDate)
    {
        $query = "SELECT
                    name, qty, return_qty, (qty-return_qty) as total_qty, unit_price, base_price,
                    (unit_price *(qty-return_qty)) as total_sales,
                    (base_price *(qty-return_qty)) as total_base,
                    (unit_price *(qty-return_qty)) - (base_price *(qty-return_qty)) as total_profit
                     FROM (
                        select
                          a.name, coalesce(a.qty,0) as qty,
                          COALESCE(b.qty,0) as return_qty,
                          a.unit_price,
                          a.base_price
                        from
                        (
                          select it.name,
                            SUM(sit.quantity_ordered) as qty,
                            c.unit_price,
                            po.base_price
                            FROM rollrock_franchisor.sales_order so
                            LEFT JOIN rollrock_franchisor.sales_order_item sit on so.id = sit.order_id
							LEFT JOIN rollrock_franchisor.item it on sit.item_id = it.id
                            LEFT JOIN rollrock_franchisor.catalog c on it.id = c.item_id
                            LEFT JOIN (
								select poi.item_id, i.name, po.supplier_name,
								DATE_FORMAT(po.ordered_at, '%d-%m-%Y') as ordered_at,
								poi.quantity_ordered, it.name as unit, poi.unit_nett,
                                (poi.unit_nett + ((po.shipping_charges / (select COUNT(x.id) from rollrock_franchisor.purchase_order_item x where x.order_id = po.id)) / poi.quantity_ordered)) as base_price,
								((poi.unit_nett + (po.shipping_charges / (select COUNT(x.id) from rollrock_franchisor.purchase_order_item x where x.order_id = po.id))) * poi.quantity_ordered) as total,
								(select COALESCE(sum(quantity_ordered),0)
									from rollrock_franchisor.purchase_order_item pot,
									rollrock_franchisor.purchase_order po where pot.order_id = po.id
									and pot.item_id = poi.item_id and receiving_status != 'completed' and receiving_status != 'disputed')
								as qty_pending
							from rollrock_franchisor.purchase_order_item poi,
								rollrock_franchisor.purchase_order po,
								rollrock_franchisor.item_fraction it,
								rollrock_franchisor.item i
							where poi.order_id = po.id
								and po.document_status = 'finished'
								and poi.item_id = i.id
								and ordered_at = (SELECT max(po.ordered_at)
									from rollrock_franchisor.purchase_order po,
									rollrock_franchisor.purchase_order_item pot
									where pot.order_id = po.id and pot.item_id = poi.item_id and po.document_status = 'finished')
								and it.id = poi.fraction_id
								) po on po.item_id = it.id
                          where so.payment_status = 'finished'  and c.is_active is true
                          and so.ordered_at <= '" . $endDate . "' and so.ordered_at >='" . $beginDate . "' ";

        if ($outletId != 0) {
            $query .= " AND so.outlet_id = " . $outletId . " ";
        }

        $query .= " group by it.name, c.unit_price
                        ) a
                        LEFT JOIN (
                            select
                                it.name,
                                SUM(srt.quantity) as qty
                            from rollrock_franchisor.sales_return sr, rollrock_franchisor.sales_return_item srt,
                                rollrock_franchisor.sales_order_item so,
                                rollrock_franchisor.item it,
                                rollrock_franchisor.sales_order s
                            where sr.document_status = 'finished'
                            and sr.id = srt.return_id and srt.order_item_id = so.id and so.item_id = it.id
                            and s.id = sr.sales_order_id
                            ";
        if ($outletId != 0) {
            $query .= " AND s.outlet_id = " . $outletId . " ";
        }

        $query .= " and sr.created_at <= '" . $endDate . "' and sr.created_at >='" . $beginDate . "'
                            group by it.name
                        ) b on a.name = b.name
                    ) X
                    where name is not null
                    order by qty desc, name asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getItemList()
    {
        $query = "select i.id,i.name, i.stock_available, i.safety_stock
                  from rollrock_franchisor.item i
                  where is_active = 1
                  order by name asc";

        $res = $this->conn->query($query);
        return $res;
    }


    function getStockMovement($beginDate, $endDate)
    {
        $query = "select
                    a.day_ordered, a.id, i.name, i.safety_stock, i.stock_available, (COALESCE(a.qty,0) - COALESCE(b.return_qty,0)) as stock_out, COALESCE(c.po_qty,0) as stock_in
                from
                (
                select day_ordered, id, SUM(qty) as qty FROM (
                    select DATE_FORMAT(so.ordered_at, '%Y-%m-%d') as day_ordered, sit.item_id as id, sit.quantity_ordered as qty
                    from rollrock_franchisor.sales_order so, rollrock_franchisor.sales_order_item sit
                    where so.payment_status = 'finished'
                    and so.id = sit.order_id
                    and so.ordered_at <= '" . $endDate . "' and so.ordered_at >='" . $beginDate . "'
                ) table_1
                group by day_ordered, id
                ) a
                LEFT JOIN (
                select day_ordered, id, SUM(qty) as return_qty FROM (
                    select DATE_FORMAT(so.ordered_at, '%Y-%m-%d') as day_ordered, sot.catalog_id as id, SUM(srt.quantity) as qty
                    from rollrock_franchisor.sales_return sr, rollrock_franchisor.sales_return_item srt,
                    rollrock_franchisor.sales_order so, rollrock_franchisor.sales_order_item sot
                    where sr.document_status = 'finished'
                    and sr.id = srt.return_id and sr.sales_order_id = so.id and
                    srt.order_item_id = sot.id
                    and so.ordered_at <= '" . $endDate . "' and so.ordered_at >='" . $beginDate . "'
                ) table_1
                group by day_ordered, id
                ) b on a.id = b.id and a.day_ordered = b.day_ordered
                LEFT JOIN (
                select day_ordered, id, SUM(qty) as po_qty FROM
                (
                    select DATE_FORMAT(po.eta_date, '%Y-%m-%d') as day_ordered, poi.item_id as id, poi.quantity_ordered as qty
                    from rollrock_franchisor.purchase_order po, rollrock_franchisor.purchase_order_item poi
                    where po.eta_date <= '" . $endDate . "' and  po.eta_date >='" . $beginDate . "' and poi.order_id = po.id
                ) table_1
                group by day_ordered, id
                ) c on c.id = a.id and c.day_ordered = a.day_ordered
                LEFT JOIN rollrock_franchisor.item i on i.id = a.id
                WHERE i.name is not null
                order by a.id, a.day_ordered asc";
        // echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getDataRefund($outlet)
    {
        $outlet = implode("', '", $outlet);
        $query = "
                    select SUM(sr.total) as total
                    from rollrock_franchisor.sales_return sr, rollrock_franchisor.sales_order so where sr.document_status <> 'finished'
                    and sr.sales_order_id = so.id and so.outlet_id in ('$outlet')
                    ";
        $res = $this->conn->query($query);
        return $res;
    }

    function getUnpaidSupplier($outletId = 0)
    {
        $outletFilter = '';
        if ((int)$outletId > 0) {
            $outletFilter = ' and outlet_id = ' . (int)$outletId;
        }
        $query = "select SUM(total_bill) as total from rollrock_franchisor.purchase_order where
                    LOWER(COALESCE(receiving_status, '')) = 'completed'
                    and LOWER(COALESCE(payment_status, '')) <> 'finished'
                    and LOWER(COALESCE(document_status, '')) not in ('void', 'cancelled')" . $outletFilter;
        $res = $this->conn->query($query);
        return $res;
    }

    function getPendingSO()
    {
        $query = "SELECT so.id, o.name, so.code, so.type, so.order_status, so.delivery_status, so.payment_status,
                DATE_FORMAT(so.ordered_at, '%d-%M-%Y') as ordered_at, so.subtotal_nett, so.shipping_charges, so.total_bill
                FROM rollrock_franchisor.sales_order so, rollrock_franchisor.outlet o
                where o.id = so.outlet_id and order_status != 'finished' and LOWER(order_status) != 'cancelled'
                order by so.ordered_at desc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getAllPO($status, $firstDate, $endDate)
    {
        $query = "SELECT po.id, po.code, s.name as supplier_name, po.document_status, po.receiving_status, po.payment_status,
            DATE_FORMAT(po.ordered_at, '%d-%M-%Y') as ordered_at,
            DATE(po.receiving_at) as delivered_at,
            TRIM(s.top) as top_days,
            CASE WHEN po.receiving_at IS NOT NULL AND TRIM(s.top) REGEXP '^[0-9]+$'
                THEN DATE_ADD(DATE(po.receiving_at), INTERVAL CAST(s.top AS UNSIGNED) DAY)
                ELSE NULL END as due_date,
            po.subtotal_nett, po.shipping_charges, po.total_bill,
            (select count(f.id) from rollrock_franchisor.attachment_file f where ref_id = po.id)
            as file_count
            FROM rollrock_franchisor.purchase_order po, rollrock_franchisor.supplier s
            where
            s.id = po.supplier_id and
            ordered_at >= '" . $firstDate . "' and ordered_at < DATE_ADD('" . $endDate . "', INTERVAL 1 DAY)";
        if ($status != 'all') {
            $query .= " and document_status like '%" . $status . "%' ";
        }
        $query .= " order by po.ordered_at desc";
        // print $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getPendingPO()
    {
        $query = "SELECT po.id, po.code, po.document_status, po.receiving_status, po.payment_status,
            DATE_FORMAT(po.ordered_at, '%d-%M-%Y') as ordered_at, po.subtotal_nett, po.shipping_charges, po.total_bill
            FROM rollrock_franchisor.purchase_order po
            where document_status <> 'finished'
            order by po.ordered_at desc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getAttachmentById($file_id)
    {
        $file_id = intval($file_id);
        $query = "SELECT id, ref_id, type, url, s3_key, remarks
                FROM `rollrock_franchisor`.`attachment_file`
                WHERE id = $file_id
                LIMIT 1";
        return $this->conn->query($query);
    }

    function getAttachment($ref_id)
    {
        $query = "SELECT * from rollrock_franchisor.attachment_file where ref_id = $ref_id";
        $res = $this->conn->query($query);
        return $res;
    }

    function updateSalesData($id, $val)
    {
        $query = "UPDATE rollrock_franchisor.sales_order
                set
                  type = '$val->type',
                  order_status = '$val->order_status',
                  delivery_status = '$val->delivery_status',
                  payment_status = '$val->payment_status',
                  shipping_charges = $val->shipping_charges,
                  total_bill = $val->total_bill
                where id = $id";
        $res = $this->conn->query($query);
        return $res;
    }

    function updatePurchaseData($id, $val)
    {
        $receivingStatus = strtolower((string)$val->receiving_status);
        $receivingAt = $receivingStatus === 'completed' ? 'COALESCE(receiving_at, NOW())' : 'receiving_at';
        $query = "UPDATE rollrock_franchisor.purchase_order
                set
                  document_status = '$val->document_status',
                  receiving_status = '$val->receiving_status',
                  payment_status = '$val->payment_status',
                  receiving_at = $receivingAt,
                  shipping_charges = $val->shipping_charges,
                  total_bill = $val->total_bill
                where id = $id";
        echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function addAttachment($id, $url, $remarks)
    {
        $query = "INSERT INTO `rollrock_franchisor`.`attachment_file`
                    (
                    `ref_id`,
                    `type`,
                    `url`,
                    `remarks`)
                    VALUES
                    (
                        " . $id . ", 'purchase_order', '" . $url . "', '" . $remarks . "')
                    ";
        // echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function addAttachmentV2($id, $url, $remarks, $s3_key = null)
    {
        $id = intval($id);
        $type = 'purchase_order';

        $url = $this->conn->real_escape_string($url);
        $remarks = $this->conn->real_escape_string($remarks);
        $s3_key = $this->conn->real_escape_string($s3_key);

        $query = "INSERT INTO `rollrock_franchisor`.`attachment_file`
                    (`ref_id`, `type`, `url`, `s3_key`, `remarks`)
                VALUES
                    ($id, '$type', '$url', '$s3_key', '$remarks')";

        return $this->conn->query($query);
    }

    function deleteAttachment($file_id)
    {
        $file_id = intval($file_id);
        $query = "DELETE FROM `rollrock_franchisor`.`attachment_file`
                WHERE id = $file_id";
        return $this->conn->query($query);
    }

    function listRestock()
    {
        $query = " select
                    i.id, i.name, i.stock_available, i.safety_stock, a.base_price, c.unit_price,
                    (c.unit_price -(a.total/a.quantity_ordered)) as profit,
                    a.supplier_name, a.ordered_at, a.quantity_ordered, a.unit, a.unit_nett, a.total, COALESCE(a.qty_pending,0) as qty_pending,
                    GREATEST(i.safety_stock - i.stock_available - COALESCE(a.qty_pending,0), 0) as recommended_qty,
                    IF(i.stock_available - i.safety_stock + COALESCE(a.qty_pending,0) < 2, 'RESTOCK', '') as restock,
                    i.category, i.weight
                    from
                    rollrock_franchisor.item i
                    LEFT JOIN rollrock_franchisor.catalog c on c.item_id = i.id
                    LEFT JOIN (
                    select poi.item_id, po.supplier_name,
                        DATE_FORMAT(po.ordered_at, '%d-%m-%Y') as ordered_at,
                        poi.quantity_ordered, it.name as unit, poi.unit_nett,
                        (poi.unit_nett + ((po.shipping_charges / (select COUNT(x.id) from rollrock_franchisor.purchase_order_item x where x.order_id = po.id))/ poi.quantity_ordered)) as base_price,
                        ((poi.unit_nett + ((po.shipping_charges / (select COUNT(x.id) from rollrock_franchisor.purchase_order_item x where x.order_id = po.id))/ poi.quantity_ordered)) * poi.quantity_ordered) as total,
                        (select COALESCE(sum(quantity_ordered),0)
                            from rollrock_franchisor.purchase_order_item pot,
                            rollrock_franchisor.purchase_order po where pot.order_id = po.id
                            and pot.item_id = poi.item_id and receiving_status != 'completed' and receiving_status != 'disputed')
                        as qty_pending
                    from rollrock_franchisor.purchase_order_item poi,
                        rollrock_franchisor.purchase_order po,
                        rollrock_franchisor.item_fraction it
                    where poi.order_id = po.id and po.document_status = 'finished'
                        and ordered_at = (SELECT max(po.ordered_at)
                            from rollrock_franchisor.purchase_order po,
                            rollrock_franchisor.purchase_order_item pot
                            where pot.order_id = po.id and pot.item_id = poi.item_id and po.document_status = 'finished')
                        and it.id = poi.fraction_id
                    ) a on a.item_id = i.id
					where  i.is_active is true and i.is_deleted is false and i.is_stockable is true and c.is_active is true
                    and i.category IN ('DRY', 'FROZEN', 'COLD')
                    order by restock desc, name asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function updateSafetyStock($itemId, $safetyStock)
    {
        $itemId = intval($itemId);
        $safetyStock = max(0, intval($safetyStock));
        return $this->conn->query("UPDATE rollrock_franchisor.item SET safety_stock = $safetyStock WHERE id = $itemId LIMIT 1");
    }

    function listRestockEquipment()
    {
        $query = " select
                    i.id, i.name, i.stock_available, i.safety_stock, a.base_price, c.unit_price,
                    (c.unit_price -(a.total/a.quantity_ordered)) as profit,
                    a.supplier_name, a.ordered_at, a.quantity_ordered, a.unit, a.unit_nett, a.total, COALESCE(a.qty_pending,0) as qty_pending,
                    GREATEST(i.safety_stock - i.stock_available - COALESCE(a.qty_pending,0), 0) as recommended_qty,
                    IF(i.stock_available - i.safety_stock + COALESCE(a.qty_pending,0) < 2, 'RESTOCK', '') as restock,
                    i.category, i.weight
                    from
                    rollrock_franchisor.item i
                    LEFT JOIN rollrock_franchisor.catalog c on c.item_id = i.id
                    LEFT JOIN (
                    select poi.item_id, po.supplier_name,
                        DATE_FORMAT(po.ordered_at, '%d-%m-%Y') as ordered_at,
                        poi.quantity_ordered, it.name as unit, poi.unit_nett,
                        (poi.unit_nett + ((po.shipping_charges / (select COUNT(x.id) from rollrock_franchisor.purchase_order_item x where x.order_id = po.id))/ poi.quantity_ordered)) as base_price,
                        ((poi.unit_nett + ((po.shipping_charges / (select COUNT(x.id) from rollrock_franchisor.purchase_order_item x where x.order_id = po.id))/ poi.quantity_ordered)) * poi.quantity_ordered) as total,
                        (select COALESCE(sum(quantity_ordered),0)
                            from rollrock_franchisor.purchase_order_item pot,
                            rollrock_franchisor.purchase_order po where pot.order_id = po.id
                            and pot.item_id = poi.item_id and receiving_status != 'completed' and receiving_status != 'disputed')
                        as qty_pending
                    from rollrock_franchisor.purchase_order_item poi,
                        rollrock_franchisor.purchase_order po,
                        rollrock_franchisor.item_fraction it
                    where poi.order_id = po.id and po.document_status = 'finished'
                        and ordered_at = (SELECT max(po.ordered_at)
                            from rollrock_franchisor.purchase_order po,
                            rollrock_franchisor.purchase_order_item pot
                            where pot.order_id = po.id and pot.item_id = poi.item_id and po.document_status = 'finished')
                        and it.id = poi.fraction_id
                    ) a on a.item_id = i.id
					where  i.is_active is true and i.is_deleted is false and i.is_stockable is true and c.is_active is true
                    and i.category IN ('EQUIPMENT')
                    order by restock desc, name asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getPO($status)
    {
        $query = "SELECT * FROM rollrock_franchisor.purchase_order";
        if ($status == 'pending') {
            $query .= " WHERE document_status <> 'finished'";
        }

        $res = $this->conn->query($query);
        return $res;
    }
}
