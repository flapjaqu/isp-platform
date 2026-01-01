<?php
/**
 * OLT API Controller
 * 
 * Handles RESTful API endpoints for OLT/ACS management
 */

require_once __DIR__ . '/../../includes/classes/OltIntegration.php';

class OltController {
    private $olt;
    private $db;
    private $requestMethod;
    private $oltId;
    private $ontId;
    
    public function __construct($db, $requestMethod, $oltId = null, $ontId = null) {
        $this->db = $db;
        $this->requestMethod = $requestMethod;
        $this->oltId = $oltId;
        $this->ontId = $ontId;
        
        // Initialize OLT integration
        $this->olt = new OltIntegration($db);
    }
    
    public function processRequest() {
        switch ($this->requestMethod) {
            case 'GET':
                if ($this->oltId !== null) {
                    if ($this->ontId !== null) {
                        $response = $this->getOnt($this->oltId, $this->ontId);
                    } else {
                        $response = $this->getOlt($this->oltId);
                    }
                } else {
                    $response = $this->getAllOlts();
                }
                break;
                
            case 'POST':
                $response = $this->createOlt();
                break;
                
            case 'PUT':
                if ($this->oltId === null) {
                    $response = $this->notFoundResponse();
                    break;
                }
                $response = $this->updateOlt($this->oltId);
                break;
                
            case 'DELETE':
                if ($this->oltId === null) {
                    $response = $this->notFoundResponse();
                    break;
                }
                $response = $this->deleteOlt($this->oltId);
                break;
                
            default:
                $response = $this->notFoundResponse();
                break;
        }
        
        header($response['status_code_header']);
        if ($response['body']) {
            echo $response['body'];
        }
    }
    
    private function getAllOlts() {
        try {
            $olts = $this->olt->listOlts();
            
            $response['status_code_header'] = 'HTTP/1.1 200 OK';
            $response['body'] = json_encode([
                'success' => true,
                'data' => $olts
            ]);
            
            return $response;
            
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }
    
    private function getOlt($id) {
        try {
            $olt = $this->olt->getOltInfo($id);
            
            if (!$olt) {
                return $this->notFoundResponse();
            }
            
            $response['status_code_header'] = 'HTTP/1.1 200 OK';
            $response['body'] = json_encode([
                'success' => true,
                'data' => $olt
            ]);
            
            return $response;
            
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }
    
    private function createOlt() {
        try {
            $input = (array) json_decode(file_get_contents('php://input'), TRUE);
            
            if (!$this->validateOlt($input)) {
                return $this->unprocessableEntityResponse();
            }
            
            $oltId = $this->olt->addOlt($input);
            
            if ($oltId === false) {
                throw new Exception('Failed to create OLT');
            }
            
            $response['status_code_header'] = 'HTTP/1.1 201 Created';
            $response['body'] = json_encode([
                'success' => true,
                'message' => 'OLT created successfully',
                'olt_id' => $oltId
            ]);
            
            return $response;
            
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }
    
    private function updateOlt($id) {
        try {
            $input = (array) json_decode(file_get_contents('php://input'), TRUE);
            
            if (!$this->validateOlt($input, true)) {
                return $this->unprocessableEntityResponse();
            }
            
            $result = $this->olt->updateOlt($id, $input);
            
            if (!$result) {
                throw new Exception('Failed to update OLT');
            }
            
            $response['status_code_header'] = 'HTTP/1.1 200 OK';
            $response['body'] = json_encode([
                'success' => true,
                'message' => 'OLT updated successfully'
            ]);
            
            return $response;
            
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }
    
    private function deleteOlt($id) {
        try {
            $result = $this->olt->deleteOlt($id);
            
            if (!$result) {
                throw new Exception('Failed to delete OLT');
            }
            
            $response['status_code_header'] = 'HTTP/1.1 200 OK';
            $response['body'] = json_encode([
                'success' => true,
                'message' => 'OLT deleted successfully'
            ]);
            
            return $response;
            
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }
    
    private function getOnt($oltId, $ontId) {
        try {
            $ont = $this->olt->getOntInfo($ontId);
            
            if (!$ont || $ont['olt_id'] != $oltId) {
                return $this->notFoundResponse('ONT not found');
            }
            
            $response['status_code_header'] = 'HTTP/1.1 200 OK';
            $response['body'] = json_encode([
                'success' => true,
                'data' => $ont
            ]);
            
            return $response;
            
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }
    
    private function validateOlt($input, $isUpdate = false) {
        $requiredFields = ['name', 'ip_address', 'model'];
        
        if (!$isUpdate) {
            foreach ($requiredFields as $field) {
                if (!isset($input[$field]) || empty($input[$field])) {
                    return false;
                }
            }
        }
        
        // Validate IP address if provided
        if (isset($input['ip_address']) && !filter_var($input['ip_address'], FILTER_VALIDATE_IP)) {
            return false;
        }
        
        return true;
    }
    
    private function errorResponse($message) {
        $response['status_code_header'] = 'HTTP/1.1 500 Internal Server Error';
        $response['body'] = json_encode([
            'success' => false,
            'error' => $message
        ]);
        return $response;
    }
    
    private function unprocessableEntityResponse() {
        $response['status_code_header'] = 'HTTP/1.1 422 Unprocessable Entity';
        $response['body'] = json_encode([
            'success' => false,
            'error' => 'Invalid input'
        ]);
        return $response;
    }
    
    private function notFoundResponse($message = 'Not Found') {
        $response['status_code_header'] = 'HTTP/1.1 404 Not Found';
        $response['body'] = json_encode([
            'success' => false,
            'error' => $message
        ]);
        return $response;
    }
}
