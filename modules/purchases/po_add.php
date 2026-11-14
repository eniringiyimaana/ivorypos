<?php
/**
 * IvoryPOS - Add Purchase Order (Vendor Pre-selected)
 * Redirects to po_create.php with vendor pre-selected
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$vendorId = $_GET['vendor'] ?? null;

if ($vendorId) {
    $_SESSION['preselected_vendor'] = $vendorId;
}

redirect(BASE_URL . '/modules/purchases/po_create.php');