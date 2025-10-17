<?php
require 'config.php';
require 'pdf_parser.php';

// Authentication check
if (!isset($_SESSION['admin'])) {
    header("Location: login.php");
    exit();
}

// Auto-logout after 30 minutes
if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > 1800)) {
    session_destroy();
    header("Location: login.php");
    exit();
}

$message = '';
$message_type = '';

// Handle PDF Upload
if (isset($_POST['upload_pdf'])) {
    if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK) {
        $pdf_path = $_FILES['pdf_file']['tmp_name'];
        $original_name = $_FILES['pdf_file']['name'];
        
        // Validate PDF file
        if (pathinfo($original_name, PATHINFO_EXTENSION) !== 'pdf') {
            $message = "❌ Please upload a valid PDF file.";
            $message_type = 'error';
        } else {
            // Extract text from PDF
            $pdf_text = extractTextFromPDF($pdf_path);
            
            if (!$pdf_text) {
                $pdf_text = extractTextFromPDFFallback();
                $message = "⚠️ Using sample data (PDF parsing not configured). ";
            }
            
            if ($pdf_text) {
                $parser = new PDFSeatingParser();
                $students_data = $parser->parseText($pdf_text);
                
                if (!empty($students_data)) {
                    // Clear existing data
                    $conn->query("TRUNCATE TABLE students");
                    
                    // Insert new data
                    $stmt = $conn->prepare("INSERT INTO students (roll_no, department, semester, room_number, seat_row, seat_column, seat_number, subject_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    
                    $inserted_count = 0;
                    $errors = [];
                    
                    foreach ($students_data as $student) {
                        $stmt->bind_param("ssssiiis", 
                            $student['roll_no'],
                            $student['department'],
                            $student['semester'],
                            $student['room_number'],
                            $student['seat_row'],
                            $student['seat_column'],
                            $student['seat_number'],
                            $student['subject_code']
                        );
                        
                        if ($stmt->execute()) {
                            $inserted_count++;
                        } else {
                            $errors[] = $student['roll_no'];
                        }
                    }
                    
                    if (!empty($errors)) {
                        $message .= "⚠️ Some entries failed: " . implode(', ', array_slice($errors, 0, 5)) . (count($errors) > 5 ? '...' : '');
                    }
                    
                    $message .= "✅ Successfully imported $inserted_count student records!";
                    $message_type = 'success';
                } else {
                    $message = "❌ No data could be extracted from the PDF.";
                    $message_type = 'error';
                }
            } else {
                $message = "❌ Could not extract text from PDF file.";
                $message_type = 'error';
            }
        }
    } else {
        $message = "❌ Please select a valid PDF file.";
        $message_type = 'error';
    }
}

// Handle Manual Entry
if (isset($_POST['add_manual'])) {
    $roll_no = strtoupper(trim($_POST['roll_no']));
    $department = strtoupper(trim($_POST['department']));
    $semester = trim($_POST['semester']);
    $room_number = trim($_POST['room_number']);
    $seat_row = $_POST['seat_row'] ?? null;
    $seat_column = $_POST['seat_column'] ?? null;
    $seat_number = $_POST['seat_number'] ?? null;
    $subject_code = trim($_POST['subject_code']);
    
    // Validate input
    if (empty($roll_no) || empty($department) || empty($semester) || empty($room_number)) {
        $message = "❌ Please fill all required fields.";
        $message_type = 'error';
    } else {
        $sql = "INSERT INTO students (roll_no, department, semester, room_number, seat_row, seat_column, seat_number, subject_code) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                department=VALUES(department), semester=VALUES(semester), room_number=VALUES(room_number),
                seat_row=VALUES(seat_row), seat_column=VALUES(seat_column), seat_number=VALUES(seat_number), subject_code=VALUES(subject_code)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssiiis", $roll_no, $department, $semester, $room_number, $seat_row, $seat_column, $seat_number, $subject_code);
        
        if ($stmt->execute()) {
            $message = "✅ Student added/updated successfully!";
            $message_type = 'success';
        } else {
            $message = "❌ Error: " . $conn->error;
            $message_type = 'error';
        }
    }
}

// Handle Clear Data
if (isset($_POST['clear_data'])) {
    $conn->query("TRUNCATE TABLE students");
    $message = "✅ All data cleared successfully!";
    $message_type = 'success';
}

// Get statistics
$total_students = $conn->query("SELECT COUNT(*) as total FROM students")->fetch_assoc()['total'];
$total_rooms = $conn->query("SELECT COUNT(DISTINCT room_number) as total FROM students")->fetch_assoc()['total'];
$total_depts = $conn->query("SELECT COUNT(DISTINCT department) as total FROM students")->fetch_assoc()['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - SeatMaster</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        /* Header Styles */
        .header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            display: flex;
            justify-content: between;
            align-items: center;
        }
        
        .header h1 {
            color: #2c3e50;
            font-size: 28px;
        }
        
        .logout-btn {
            background: #e74c3c;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 500;
        }
        
        .logout-btn:hover {
            background: #c0392b;
        }
        
        /* Message Styles */
        .message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #3498db;
        }
        
        .stat-card h3 {
            font-size: 32px;
            color: #2c3e50;
            margin-bottom: 5px;
        }
        
        .stat-card p {
            color: #7f8c8d;
            font-weight: 500;
        }
        
        /* Section Styles */
        .section {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .section h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #ecf0f1;
        }
        
        /* Form Styles */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #2c3e50;
        }
        
        input, select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ecf0f1;
            border-radius: 5px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }
        
        input:focus, select:focus {
            outline: none;
            border-color: #3498db;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }
        
        .btn-primary {
            background: #3498db;
            color: white;
        }
        
        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: #27ae60;
            color: white;
        }
        
        .btn-success:hover {
            background: #219a52;
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: #e74c3c;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c0392b;
            transform: translateY(-2px);
        }
        
        .btn-warning {
            background: #f39c12;
            color: white;
        }
        
        .btn-warning:hover {
            background: #d35400;
        }
        
        /* Table Styles */
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ecf0f1;
        }
        
        th {
            background: #34495e;
            color: white;
            font-weight: 500;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* File Upload */
        .file-upload {
            border: 2px dashed #bdc3c7;
            border-radius: 5px;
            padding: 30px;
            text-align: center;
            margin-bottom: 20px;
            transition: border-color 0.3s ease;
        }
        
        .file-upload:hover {
            border-color: #3498db;
        }
        
        .file-upload input {
            border: none;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .section {
                padding: 20px;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>🎓 SeatMaster - Admin Panel</h1>
            <div>
                <span style="margin-right: 15px; color: #7f8c8d;">Welcome, <?php echo $_SESSION['admin']; ?></span>
                <a href="logout.php" class="btn btn-danger">🚪 Logout</a>
            </div>
        </div>
        
        <!-- Messages -->
        <?php if ($message): ?>
            <div class="message <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3><?php echo $total_students; ?></h3>
                <p>Total Students</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $total_rooms; ?></h3>
                <p>Exam Rooms</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $total_depts; ?></h3>
                <p>Departments</p>
            </div>
            <div class="stat-card">
                <h3><?php echo date('H:i'); ?></h3>
                <p>Current Time</p>
            </div>
        </div>
        
        <!-- PDF Upload Section -->
        <div class="section">
            <h2>📁 Upload Seating Arrangement PDF</h2>
            <form method="POST" enctype="multipart/form-data">
                <div class="file-upload">
                    <input type="file" name="pdf_file" accept=".pdf" required>
                    <p style="margin-top: 10px; color: #7f8c8d;">Select the seating arrangement PDF file</p>
                </div>
                <button type="submit" name="upload_pdf" class="btn btn-primary">🚀 Upload & Process PDF</button>
            </form>
            
            <div style="background: #fff3cd; padding: 15px; border-radius: 5px; margin-top: 20px;">
                <strong>📝 Note:</strong> For PDF parsing, download <a href="https://www.xpdfreader.com/download.html" target="_blank">pdftotext.exe</a> 
                and place it in the application folder. The system will use sample data if PDF parsing is not available.
            </div>
        </div>
        
        <!-- Manual Entry Section -->
        <div class="section">
            <h2>👨‍💻 Manual Student Entry</h2>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Roll Number *</label>
                        <input type="text" name="roll_no" placeholder="S3AD1" required>
                    </div>
                    <div class="form-group">
                        <label>Department *</label>
                        <input type="text" name="department" placeholder="AD" required>
                    </div>
                    <div class="form-group">
                        <label>Semester *</label>
                        <input type="text" name="semester" placeholder="3" required>
                    </div>
                    <div class="form-group">
                        <label>Room Number *</label>
                        <input type="text" name="room_number" placeholder="CC 209" required>
                    </div>
                    <div class="form-group">
                        <label>Seat Row</label>
                        <input type="number" name="seat_row" placeholder="1" min="1">
                    </div>
                    <div class="form-group">
                        <label>Seat Column</label>
                        <input type="number" name="seat_column" placeholder="1" min="1">
                    </div>
                    <div class="form-group">
                        <label>Seat Number</label>
                        <input type="number" name="seat_number" placeholder="1" min="1">
                    </div>
                    <div class="form-group">
                        <label>Subject Code</label>
                        <input type="text" name="subject_code" placeholder="CET415">
                    </div>
                </div>
                <button type="submit" name="add_manual" class="btn btn-success">➕ Add/Update Student</button>
            </form>
        </div>
        
        <!-- Data Management -->
        <div class="section">
            <h2>🗃️ Data Management</h2>
            <form method="POST" onsubmit="return confirm('⚠️ Are you sure you want to clear ALL data? This action cannot be undone!');">
                <button type="submit" name="clear_data" class="btn btn-danger">🗑️ Clear All Data</button>
            </form>
        </div>
        
        <!-- Current Data Section -->
        <div class="section">
            <h2>📊 Current Seating Data (<?php echo $total_students; ?> records)</h2>
            <div class="table-container">
                <?php
                $result = $conn->query("SELECT * FROM students ORDER BY room_number, seat_row, seat_column LIMIT 500");
                if ($result->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Roll No</th>
                                <th>Department</th>
                                <th>Semester</th>
                                <th>Room</th>
                                <th>Row</th>
                                <th>Column</th>
                                <th>Seat No</th>
                                <th>Subject</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?php echo $row['roll_no']; ?></strong></td>
                                    <td><?php echo $row['department']; ?></td>
                                    <td><?php echo $row['semester']; ?></td>
                                    <td><?php echo $row['room_number']; ?></td>
                                    <td><?php echo $row['seat_row'] ?: '-'; ?></td>
                                    <td><?php echo $row['seat_column'] ?: '-'; ?></td>
                                    <td><?php echo $row['seat_number'] ?: '-'; ?></td>
                                    <td><?php echo $row['subject_code'] ?: '-'; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php if ($total_students > 500): ?>
                        <p style="text-align: center; margin-top: 15px; color: #7f8c8d;">
                            Showing 500 of <?php echo $total_students; ?> records
                        </p>
                    <?php endif; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px; color: #7f8c8d;">
                        <h3>📭 No Data Found</h3>
                        <p>Upload a PDF file or add students manually to see data here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>