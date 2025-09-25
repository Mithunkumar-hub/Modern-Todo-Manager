-- Create database
CREATE DATABASE IF NOT EXISTS todo_manager;
USE todo_manager;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tasks table
CREATE TABLE tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    deadline DATETIME NOT NULL,
    priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
    status ENUM('pending', 'completed') DEFAULT 'pending',
    assigned_to INT NOT NULL,
    created_by INT NOT NULL,
    completed_at TIMESTAMP NULL,
    reminder_4h BOOLEAN DEFAULT FALSE,
    reminder_2h BOOLEAN DEFAULT FALSE,
    overdue_notified BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

-- Insert default admin user (password: admin123)
INSERT INTO users (username, email, password, role) VALUES 
('admin', 'admin@todo.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Insert sample users (password: password123)
INSERT INTO users (username, email, password, role) VALUES 
('john_doe', 'john@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user'),
('jane_smith', 'jane@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user');

-- Insert sample tasks
INSERT INTO tasks (title, description, deadline, priority, assigned_to, created_by) VALUES 
('Complete Project Documentation', 'Write comprehensive documentation for the new project', DATE_ADD(NOW(), INTERVAL 2 DAY), 'high', 2, 1),
('Review Code Changes', 'Review the latest pull requests and provide feedback', DATE_ADD(NOW(), INTERVAL 1 DAY), 'medium', 3, 1),
('Update Database Schema', 'Apply the new database migration scripts', DATE_ADD(NOW(), INTERVAL 3 HOUR), 'high', 2, 1),
('Prepare Monthly Report', 'Create monthly performance and analytics report', DATE_ADD(NOW(), INTERVAL 5 DAY), 'medium', 2, 1);