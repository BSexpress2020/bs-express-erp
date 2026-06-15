<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * API Endpoint to save customer data along with their locations.
 * Receives a JSON payload with customer and locations data.
 * Handles both creating new customers/locations and updating existing ones.
 * Uses a database transaction to ensure data integrity.
 */

// Set header to return JSON content type
header('Content-Type: application/json');

// It's crucial to include the Composer autoloader and our custom functions
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

// Prepare a default response array
$response = ['success' => false, 'error' => 'An unknown error occurred.'];

// Use a variable for the PDO connection to ensure it's accessible in the catch block
$pdo = null;

try {
    // 1. --- Security and Initial Checks ---
    // Ensure a user is logged in to perform this action
    requireLogin();
    $currentUser = getCurrentUser();

    // Only allow POST request method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); // Method Not Allowed
        throw new Exception('Invalid request method. Only POST is accepted.');
    }

    // 2. --- Get and Decode Payload ---
    // Get the raw JSON payload from the request body
    $json_payload = file_get_contents('php://input');
    $data = json_decode($json_payload, true);

    // Check if JSON decoding was successful and the required customer data exists
    if (json_last_error() !== JSON_ERROR_NONE || empty($data['customer'])) {
        http_response_code(400); // Bad Request
        throw new Exception('Invalid or empty JSON payload provided.');
    }

    // Extract customer and locations data from the payload
    $customerData = $data['customer'];
    $locationsData = $data['locations'] ?? [];

    // 3. --- Database and Manager Setup ---
    // Instantiate the manager class that handles database logic
    $customerManager = new CustomerManager();
    // Get the PDO connection instance
    $pdo = Database::getInstance()->getConnection();

    // 4. --- Database Transaction ---
    // Begin a transaction to ensure all or nothing is saved
    $pdo->beginTransaction();

    // Save the main customer data.
    // The `saveCustomer` method is expected to handle both INSERT (if ID is null) and UPDATE (if ID exists).
    
    // --- FIX: Cast the customer ID to an integer if it exists ---
    $customerId = !empty($customerData['id']) ? (int)$customerData['id'] : null;
    
    $savedCustomerId = $customerManager->saveCustomer($customerData, $customerId, $currentUser['id']);

    // If saving the customer failed, throw an exception to trigger a rollback
    if (!$savedCustomerId) {
        throw new Exception('Failed to save the main customer data.');
    }

    // Now, process all associated locations
    foreach ($locationsData as $location) {
        // Ensure each location is linked to the correct (newly saved) customer
        $location['customer_id'] = $savedCustomerId;
        
        // The `saveLocation` method is expected to handle both INSERT and UPDATE
        if (!$customerManager->saveLocation($location)) {
            // If any single location fails to save, the entire operation must be rolled back
            throw new Exception('Failed to save a location address. Rolling back all changes.');
        }
    }

    // 5. --- Commit and Respond ---
    // If all database operations were successful, commit the transaction
    $pdo->commit();

    // Prepare a success response
    $response['success'] = true;
    $response['message'] = 'Customer and all locations were saved successfully.';
    $response['customerId'] = $savedCustomerId;
    unset($response['error']); // Remove the default error message

} catch (Throwable $e) {
    // An error occurred, so we must roll back the transaction if it was started
    // Check if $pdo was initialized and if a transaction is active
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // Set the error message in the response. If no specific HTTP code was set, use 500.
    if (http_response_code() === 200) {
        http_response_code(500); // Internal Server Error
    }
    
    // Provide a more detailed error message for easier debugging
    $response['error'] = $e->getMessage();
}

// Finally, echo the final JSON response to the client
echo json_encode($response);
