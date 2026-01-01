<?php

use PHPUnit\Framework\TestCase;
use ISP\Core\Validator;

class ValidatorTest extends TestCase
{
    /**
     * @var Validator
     */
    private $validator;
    
    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new Validator();
    }
    
    public function testIsEmailValid()
    {
        $this->assertTrue($this->validator->isEmail('test@example.com'));
        $this->assertTrue($this->validator->isEmail('user.name+tag@example.co.uk'));
        $this->assertFalse($this->validator->isEmail('invalid-email'));
        $this->assertFalse($this->validator->isEmail('user@.com'));
    }
    
    public function testIsRequired()
    {
        $this->assertTrue($this->validator->isRequired('not empty'));
        $this->assertFalse($this->validator->isRequired(''));
        $this->assertFalse($this->validator->isRequired(null));
        $this->assertFalse($this->validator->isRequired('   '));
    }
    
    public function testGetErrors()
    {
        // Test that errors array is initially empty
        $this->assertEmpty($this->validator->getErrors());
        
        // Add an error and check it's returned
        $this->validator->addError('field', 'This is an error');
        $errors = $this->validator->getErrors();
        
        $this->assertArrayHasKey('field', $errors);
        $this->assertEquals('This is an error', $errors['field']);
    }
    
    public function testClearErrors()
    {
        $this->validator->addError('field', 'Error');
        $this->assertNotEmpty($this->validator->getErrors());
        
        $this->validator->clearErrors();
        $this->assertEmpty($this->validator->getErrors());
    }
    
    public function testHasErrors()
    {
        $this->assertFalse($this->validator->hasErrors());
        
        $this->validator->addError('field', 'Error');
        $this->assertTrue($this->validator->hasErrors());
        
        $this->validator->clearErrors();
        $this->assertFalse($this->validator->hasErrors());
    }
}
