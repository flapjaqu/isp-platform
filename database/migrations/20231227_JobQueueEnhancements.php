<?php
/**
 * Database Migration for Enhanced JobQueue
 * Adds support for job dependencies, timeouts, and metrics
 */

class Migration_20231227_JobQueueEnhancements {
    
    public function up() {
        $pdo = get_db_connection();
        
        // Add new columns to job_queue table
        $pdo->exec("
            ALTER TABLE job_queue
            ADD COLUMN timeout_seconds INT NOT NULL DEFAULT 300 AFTER delay_until,
            ADD COLUMN max_retries INT NOT NULL DEFAULT 3 AFTER timeout_seconds,
            ADD COLUMN retry_count INT NOT NULL DEFAULT 0 AFTER max_retries,
            ADD COLUMN started_at DATETIME NULL AFTER updated_at,
            ADD COLUMN completed_at DATETIME NULL AFTER started_at,
            ADD COLUMN error_message TEXT NULL AFTER completed_at,
            ADD COLUMN pid INT NULL AFTER error_message,
            ADD COLUMN result_data LONGTEXT NULL AFTER pid,
            ADD COLUMN metadata JSON NULL AFTER result_data,
            MODIFY COLUMN priority INT NOT NULL DEFAULT 5,
            ADD INDEX idx_job_status (status),
            ADD INDEX idx_job_priority (priority),
            ADD INDEX idx_job_created (created_at);
        ");
        
        // Create job_dependencies table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS job_dependencies (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                job_id BIGINT UNSIGNED NOT NULL,
                depends_on_job_id BIGINT UNSIGNED NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (job_id) REFERENCES job_queue(id) ON DELETE CASCADE,
                FOREIGN KEY (depends_on_job_id) REFERENCES job_queue(id) ON DELETE CASCADE,
                UNIQUE KEY unq_job_dependency (job_id, depends_on_job_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        
            CREATE INDEX idx_depends_on_job_id ON job_dependencies(depends_on_job_id);
        ");
        
        // Create job_metrics table for tracking performance
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS job_metrics (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                metric_date DATE NOT NULL,
                job_type VARCHAR(100) NOT NULL,
                total_processed INT NOT NULL DEFAULT 0,
                total_failed INT NOT NULL DEFAULT 0,
                avg_duration FLOAT NOT NULL DEFAULT 0,
                max_duration FLOAT NOT NULL DEFAULT 0,
                min_duration FLOAT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unq_metric_date_job_type (metric_date, job_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        // Create job_audit_log table for tracking job state changes
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS job_audit_log (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                job_id BIGINT UNSIGNED NOT NULL,
                from_status VARCHAR(50) NOT NULL,
                to_status VARCHAR(50) NOT NULL,
                message TEXT,
                metadata JSON,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (job_id) REFERENCES job_queue(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            
            CREATE INDEX idx_job_audit_job_id ON job_audit_log(job_id);
            CREATE INDEX idx_job_audit_created ON job_audit_log(created_at);
        ");
        
        // Add triggers for job status changes
        $this->addTriggers();
        
        return true;
    }
    
    public function down() {
        $pdo = get_db_connection();
        
        // Drop triggers first
        $this->removeTriggers();
        
        // Drop tables in reverse order of creation
        $pdo->exec("DROP TABLE IF EXISTS job_audit_log");
        $pdo->exec("DROP TABLE IF EXISTS job_metrics");
        $pdo->exec("DROP TABLE IF EXISTS job_dependencies");
        
        // Revert job_queue table changes
        $pdo->exec("
            ALTER TABLE job_queue
            DROP COLUMN timeout_seconds,
            DROP COLUMN max_retries,
            DROP COLUMN retry_count,
            DROP COLUMN started_at,
            DROP COLUMN completed_at,
            DROP COLUMN error_message,
            DROP COLUMN pid,
            DROP COLUMN result_data,
            DROP COLUMN metadata,
            MODIFY COLUMN priority ENUM('high', 'normal', 'low') NOT NULL DEFAULT 'normal',
            DROP INDEX idx_job_status,
            DROP INDEX idx_job_priority,
            DROP INDEX idx_job_created;
        ");
        
        return true;
    }
    
    private function addTriggers() {
        $pdo = get_db_connection();
        
        // Drop existing triggers if they exist
        $this->removeTriggers();
        
        // Trigger for job status changes
        $pdo->exec("
            CREATE TRIGGER after_job_status_change
            AFTER UPDATE ON job_queue
            FOR EACH ROW
            BEGIN
                IF OLD.status != NEW.status THEN
                    INSERT INTO job_audit_log (job_id, from_status, to_status, created_at)
                    VALUES (NEW.id, OLD.status, NEW.status, NOW());
                    
                    -- Update metrics when job completes
                    IF NEW.status = 'completed' THEN
                        UPDATE job_metrics
                        SET 
                            total_processed = total_processed + 1,
                            avg_duration = (
                                (total_processed * avg_duration) + 
                                TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at)
                            ) / (total_processed + 1),
                            max_duration = GREATEST(
                                max_duration, 
                                TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at)
                            ),
                            min_duration = LEAST(
                                IF(min_duration = 0, 999999, min_duration),
                                TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at)
                            ),
                            updated_at = NOW()
                        WHERE job_type = NEW.job_type 
                        AND metric_date = CURDATE();
                        
                        IF ROW_COUNT() = 0 THEN
                            INSERT INTO job_metrics (
                                metric_date, 
                                job_type, 
                                total_processed,
                                avg_duration,
                                max_duration,
                                min_duration
                            ) VALUES (
                                CURDATE(),
                                NEW.job_type,
                                1,
                                TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at),
                                TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at),
                                TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at)
                            );
                        END IF;
                    END IF;
                END IF;
                
                -- Update timestamps
                IF NEW.status = 'running' AND OLD.status != 'running' THEN
                    SET NEW.started_at = NOW();
                ELSEIF NEW.status IN ('completed', 'failed') AND OLD.status NOT IN ('completed', 'failed') THEN
                    SET NEW.completed_at = NOW();
                END IF;
            END;
        
            -- Trigger for new jobs
            CREATE TRIGGER before_job_insert
            BEFORE INSERT ON job_queue
            FOR EACH ROW
            BEGIN
                SET NEW.created_at = NOW();
                SET NEW.updated_at = NOW();
                
                -- Set default timeout if not specified
                IF NEW.timeout_seconds IS NULL OR NEW.timeout_seconds <= 0 THEN
                    SET NEW.timeout_seconds = 300; -- 5 minutes default
                END IF;
                
                -- Set default max retries if not specified
                IF NEW.max_retries IS NULL OR NEW.max_retries < 0 THEN
                    SET NEW.max_retries = 3; -- Default 3 retries
                END IF;
                
                -- Set default priority if not specified
                IF NEW.priority IS NULL OR NEW.priority < 1 OR NEW.priority > 10 THEN
                    SET NEW.priority = 5; -- Default to normal priority
                END IF;
            END;
            
            -- Trigger for job updates
            CREATE TRIGGER before_job_update
            BEFORE UPDATE ON job_queue
            FOR EACH ROW
            BEGIN
                SET NEW.updated_at = NOW();
            END;
        ");
    }
    
    private function removeTriggers() {
        $pdo = get_db_connection();
        $pdo->exec("DROP TRIGGER IF EXISTS after_job_status_change");
        $pdo->exec("DROP TRIGGER IF EXISTS before_job_insert");
        $pdo->exec("DROP TRIGGER IF EXISTS before_job_update");
    }
}

// Run migration if executed directly
if (php_sapi_name() === 'cli' && basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    $migration = new Migration_20231227_JobQueueEnhancements();
    
    $action = $argv[1] ?? 'up';
    
    if ($action === 'up') {
        echo "Running migration up...\n";
        $result = $migration->up();
    } elseif ($action === 'down') {
        echo "Running migration down...\n";
        $result = $migration->down();
    } else {
        die("Usage: php " . basename(__FILE__) . " [up|down]\n");
    }
    
    echo $result ? "Migration completed successfully\n" : "Migration failed\n";
    exit($result ? 0 : 1);
}
