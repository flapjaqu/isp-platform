<?php
/**
 * ISP-Core Validator
 * Simple, secure input validation
 * K.I.S.S. Principle - Keep It Simple, Stupid
 */

namespace ISP\Core;

class Validator {
    private array $data;
    private array $rules;
    private array $errors = [];
    private array $sanitized = [];
    
    public function __construct(array $data, array $rules) {
        $this->data = $data;
        $this->rules = $rules;
    }
    
    /**
     * Validate data against rules
     */
    public function validate(): bool {
        $this->errors = [];
        $this->sanitized = [];
        
        foreach ($this->rules as $field => $fieldRules) {
            $value = $this->data[$field] ?? null;
            $rules = explode('|', $fieldRules);
            
            foreach ($rules as $rule) {
                if (!$this->validateRule($field, $value, $rule)) {
                    break; // Stop on first error for this field
                }
            }
            
            // Sanitize the field if validation passed
            if (!isset($this->errors[$field])) {
                $this->sanitized[$field] = $this->sanitizeField($value, $fieldRules);
            }
        }
        
        return empty($this->errors);
    }
    
    /**
     * Validate individual rule
     */
    private function validateRule(string $field, mixed $value, string $rule): bool {
        // Parse rule with parameters
        $params = [];
        if (strpos($rule, ':') !== false) {
            list($rule, $paramString) = explode(':', $rule, 2);
            $params = explode(',', $paramString);
        }
        
        switch ($rule) {
            case 'required':
                return $this->validateRequired($field, $value);
            
            case 'optional':
                return true; // Optional fields don't need validation if empty
            
            case 'email':
                return $this->validateEmail($field, $value);
            
            case 'numeric':
                return $this->validateNumeric($field, $value);
            
            case 'integer':
                return $this->validateInteger($field, $value);
            
            case 'string':
                return $this->validateString($field, $value);
            
            case 'boolean':
                return $this->validateBoolean($field, $value);
            
            case 'array':
                return $this->validateArray($field, $value);
            
            case 'min':
                return $this->validateMin($field, $value, (int)($params[0] ?? 0));
            
            case 'max':
                return $this->validateMax($field, $value, (int)($params[0] ?? 0));
            
            case 'between':
                return $this->validateBetween($field, $value, (int)($params[0] ?? 0), (int)($params[1] ?? 0));
            
            case 'length':
                return $this->validateLength($field, $value, (int)($params[0] ?? 0));
            
            case 'regex':
                return $this->validateRegex($field, $value, $params[0] ?? '');
            
            case 'url':
                return $this->validateUrl($field, $value);
            
            case 'ip':
                return $this->validateIp($field, $value);
            
            case 'alpha':
                return $this->validateAlpha($field, $value);
            
            case 'alpha_num':
                return $this->validateAlphaNum($field, $value);
            
            case 'alpha_dash':
                return $this->validateAlphaDash($field, $value);
            
            case 'confirmed':
                return $this->validateConfirmed($field, $value);
            
            case 'unique':
                return $this->validateUnique($field, $value, $params[0] ?? '', $params[1] ?? $field);
            
            case 'exists':
                return $this->validateExists($field, $value, $params[0] ?? '', $params[1] ?? $field);
            
            default:
                return true; // Unknown rule, pass
        }
    }
    
    /**
     * Required field validation
     */
    private function validateRequired(string $field, mixed $value): bool {
        if ($value === null || $value === '' || (is_array($value) && empty($value))) {
            $this->errors[$field] = "Field {$field} is required";
            return false;
        }
        return true;
    }
    
    /**
     * Email validation
     */
    private function validateEmail(string $field, mixed $value): bool {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = "Field {$field} must be a valid email address";
            return false;
        }
        return true;
    }
    
    /**
     * Numeric validation
     */
    private function validateNumeric(string $field, mixed $value): bool {
        if (!is_numeric($value)) {
            $this->errors[$field] = "Field {$field} must be numeric";
            return false;
        }
        return true;
    }
    
    /**
     * Integer validation
     */
    private function validateInteger(string $field, mixed $value): bool {
        if (!filter_var($value, FILTER_VALIDATE_INT)) {
            $this->errors[$field] = "Field {$field} must be an integer";
            return false;
        }
        return true;
    }
    
    /**
     * String validation
     */
    private function validateString(string $field, mixed $value): bool {
        if (!is_string($value)) {
            $this->errors[$field] = "Field {$field} must be a string";
            return false;
        }
        return true;
    }
    
    /**
     * Boolean validation
     */
    private function validateBoolean(string $field, mixed $value): bool {
        if (!in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
            $this->errors[$field] = "Field {$field} must be a boolean value";
            return false;
        }
        return true;
    }
    
    /**
     * Array validation
     */
    private function validateArray(string $field, mixed $value): bool {
        if (!is_array($value)) {
            $this->errors[$field] = "Field {$field} must be an array";
            return false;
        }
        return true;
    }
    
    /**
     * Minimum value validation
     */
    private function validateMin(string $field, mixed $value, int $min): bool {
        if (is_numeric($value) && $value < $min) {
            $this->errors[$field] = "Field {$field} must be at least {$min}";
            return false;
        }
        if (is_string($value) && strlen($value) < $min) {
            $this->errors[$field] = "Field {$field} must be at least {$min} characters";
            return false;
        }
        return true;
    }
    
    /**
     * Maximum value validation
     */
    private function validateMax(string $field, mixed $value, int $max): bool {
        if (is_numeric($value) && $value > $max) {
            $this->errors[$field] = "Field {$field} must not exceed {$max}";
            return false;
        }
        if (is_string($value) && strlen($value) > $max) {
            $this->errors[$field] = "Field {$field} must not exceed {$max} characters";
            return false;
        }
        return true;
    }
    
    /**
     * Between validation
     */
    private function validateBetween(string $field, mixed $value, int $min, int $max): bool {
        if (is_numeric($value) && ($value < $min || $value > $max)) {
            $this->errors[$field] = "Field {$field} must be between {$min} and {$max}";
            return false;
        }
        if (is_string($value) && (strlen($value) < $min || strlen($value) > $max)) {
            $this->errors[$field] = "Field {$field} must be between {$min} and {$max} characters";
            return false;
        }
        return true;
    }
    
    /**
     * Length validation
     */
    private function validateLength(string $field, mixed $value, int $length): bool {
        if (!is_string($value) || strlen($value) !== $length) {
            $this->errors[$field] = "Field {$field} must be exactly {$length} characters";
            return false;
        }
        return true;
    }
    
    /**
     * Regex validation
     */
    private function validateRegex(string $field, mixed $value, string $pattern): bool {
        if (!preg_match($pattern, $value)) {
            $this->errors[$field] = "Field {$field} format is invalid";
            return false;
        }
        return true;
    }
    
    /**
     * URL validation
     */
    private function validateUrl(string $field, mixed $value): bool {
        if (!filter_var($value, FILTER_VALIDATE_URL)) {
            $this->errors[$field] = "Field {$field} must be a valid URL";
            return false;
        }
        return true;
    }
    
    /**
     * IP address validation
     */
    private function validateIp(string $field, mixed $value): bool {
        if (!filter_var($value, FILTER_VALIDATE_IP)) {
            $this->errors[$field] = "Field {$field} must be a valid IP address";
            return false;
        }
        return true;
    }
    
    /**
     * Alpha validation
     */
    private function validateAlpha(string $field, mixed $value): bool {
        if (!preg_match('/^[a-zA-Z]+$/', $value)) {
            $this->errors[$field] = "Field {$field} may only contain letters";
            return false;
        }
        return true;
    }
    
    /**
     * Alpha numeric validation
     */
    private function validateAlphaNum(string $field, mixed $value): bool {
        if (!preg_match('/^[a-zA-Z0-9]+$/', $value)) {
            $this->errors[$field] = "Field {$field} may only contain letters and numbers";
            return false;
        }
        return true;
    }
    
    /**
     * Alpha dash validation
     */
    private function validateAlphaDash(string $field, mixed $value): bool {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $value)) {
            $this->errors[$field] = "Field {$field} may only contain letters, numbers, dashes, and underscores";
            return false;
        }
        return true;
    }
    
    /**
     * Confirmed validation (password_confirmation, etc.)
     */
    private function validateConfirmed(string $field, mixed $value): bool {
        $confirmationField = $field . '_confirmation';
        $confirmationValue = $this->data[$confirmationField] ?? null;
        
        if ($value !== $confirmationValue) {
            $this->errors[$field] = "Field {$field} confirmation does not match";
            return false;
        }
        return true;
    }
    
    /**
     * Unique validation (database)
     */
    private function validateUnique(string $field, mixed $value, string $table, string $column): bool {
        try {
            $result = Database::queryOne(
                "SELECT COUNT(*) as count FROM {$table} WHERE {$column} = ?",
                [$value]
            );
            
            if ($result && $result['count'] > 0) {
                $this->errors[$field] = "Field {$field} already exists";
                return false;
            }
        } catch (Exception $e) {
            // Log error but don't fail validation
            error_log("Unique validation error: " . $e->getMessage());
        }
        
        return true;
    }
    
    /**
     * Exists validation (database)
     */
    private function validateExists(string $field, mixed $value, string $table, string $column): bool {
        try {
            $result = Database::queryOne(
                "SELECT COUNT(*) as count FROM {$table} WHERE {$column} = ?",
                [$value]
            );
            
            if (!$result || $result['count'] == 0) {
                $this->errors[$field] = "Selected {$field} is invalid";
                return false;
            }
        } catch (Exception $e) {
            // Log error but don't fail validation
            error_log("Exists validation error: " . $e->getMessage());
        }
        
        return true;
    }
    
    /**
     * Sanitize field value
     */
    private function sanitizeField(mixed $value, string $rules): mixed {
        if (is_string($value)) {
            // Basic HTML escaping
            $value = trim($value);
            
            // Don't escape if it's supposed to allow HTML
            if (strpos($rules, 'allow_html') === false) {
                $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            }
            
            // Convert boolean strings
            if (in_array($value, ['true', 'false'])) {
                return $value === 'true';
            }
            
            return $value;
        }
        
        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $key => $item) {
                $sanitized[$key] = $this->sanitizeField($item, $rules);
            }
            return $sanitized;
        }
        
        return $value;
    }
    
    /**
     * Get validation errors
     */
    public function getErrors(): array {
        return $this->errors;
    }
    
    /**
     * Get first error for field
     */
    public function getError(string $field): ?string {
        return $this->errors[$field] ?? null;
    }
    
    /**
     * Get first error overall
     */
    public function getFirstError(): ?string {
        return empty($this->errors) ? null : reset($this->errors);
    }
    
    /**
     * Get sanitized data
     */
    public function getSanitized(): array {
        return $this->sanitized;
    }
    
    /**
     * Get sanitized field value
     */
    public function getSanitizedField(string $field, mixed $default = null): mixed {
        return $this->sanitized[$field] ?? $default;
    }
    
    /**
     * Check if validation passed
     */
    public function passes(): bool {
        return empty($this->errors);
    }
    
    /**
     * Check if validation failed
     */
    public function fails(): bool {
        return !empty($this->errors);
    }
}
