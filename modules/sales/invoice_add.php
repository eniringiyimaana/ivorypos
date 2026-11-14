<?php
/**
 * IvoryPOS - Add Invoice (Customer Pre-selected)
 * Redirects to invoice_create.php with customer pre-selected
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$customerId = $_GET['customer'] ?? null;

if ($customerId) {
    $_SESSION['preselected_customer'] = $customerId;
}

redirect(BASE_URL . '/modules/sales/invoice_create.php');