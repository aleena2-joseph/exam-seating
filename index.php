<?php
require 'config.php';

$student_info = null;
$classroom_layout = null;
$room_students = [];
$search_performed = false;

if (isset($_POST['search'])) {
    $search_performed = true;
    $department = strtoupper(trim($_POST['department']));
    $semester = trim($_POST['semester']);
    $roll_no = strtoupper(trim($_POST['roll_no']));
    
    // Get student details
    $sql = "SELECT * FROM students WHERE department = ? AND semester = ? AND roll_no = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $department, $semester, $roll_no);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $student_info = $result->fetch_assoc();
        
        // Get all students in the same room for visual layout
        $room_sql = "SELECT * FROM students WHERE room_number = ? ORDER BY seat_row, seat_column";
        $room_stmt = $conn->prepare($room_sql);
        $room_stmt->bind_param("s", $student_info['room_number']);
        $room_stmt->execute();
        $room_result = $room_stmt->get_result();
        
        while ($student = $room_result->fetch_assoc()) {
            if ($student['seat_row'] && $student['seat_column']) {
                $room_students[$student['seat_row']][$student['seat_column']] = $student;
            }
        }
        
        // Generate classroom layout
        $classroom_layout = generateClassroomLayout($room_students, $student_info['roll_no']);
    }
}

function generateClassroomLayout($students, $current_roll_no) {
    if (empty($students)) return '';
    
    // Find max rows and columns
    $max_row = max(array_keys($students));
    $max_col = 0;
    foreach ($students as $row => $cols) {
        if (!empty($cols)) {
            $max_col = max($max_col, max(array_keys($cols)));
        }
    }
    
    // Ensure minimum layout size
    $max_row = max($max_row, 3);
    $max_col = max($max_col, 4);
    
    $html = '<div class="classroom-layout">';
    $html .= '<h3>🏫 Classroom Layout - ' . (isset($students[1][1]['room_number']) ? $students[1][1]['room_number'] : '') . '</h3>';
    $html .= '<div class="teacher-desk">🎓 Teacher\'s Desk</div>';
    $html .= '<div class="seating-grid">';
    
    // Column headers
    $html .= '<div class="grid-header">';
    $html .= '<div class="seat empty corner"></div>';
    for ($col = 1; $col <= $max_col; $col++) {
        $html .= '<div class="column-header">Column ' . $col . '</div>';
    }
    $html .= '</div>';
    
    // Rows with seats
    for ($row = 1; $row <= $max_row; $row++) {
        $html .= '<div class="seat-row">';
        $html .= '<div class="row-header">Row ' . $row . '</div>';
        
        for ($col = 1; $col <= $max_col; $col++) {
            if (isset($students[$row][$col])) {
                $student = $students[$row][$col];
                $is_current = ($student['roll_no'] == $current_roll_no);
                $html .= '<div class="seat ' . ($is_current ? 'current-student' : 'occupied') . '" title="' . $student['roll_no'] . ' - ' . $student['department'] . '">';
                $html .= '<div class="seat-number">' . ($student['seat_number'] ?: '') . '</div>';
                $html .= '<div class="roll-no">' . $student['roll_no'] . '</div>';
                $html .= '</div>';
            } else {
                $seat_num = (($row - 1) * $max_col + $col);
                $html .= '<div class="seat available">';
                $html .= '<div class="seat-number">' . $seat_num . '</div>';
                $html .= '<div class="roll-no">Available</div>';
                $html .= '</div>';
            }
        }
        $html .= '</div>';
    }
    
    $html .= '</div>';
    $html .= '</div>';
    
    return $html;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SeatMaster - Find Your Exam Seat</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        /* Header Styles */
        .header {
            text-align: center;
            margin-bottom: 40px;
            color: white;
        }
        
        .header h1 {
            font-size: 3em;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        
        .header p {
            font-size: 1.2em;
            opacity: 0.9;
        }
        
        /* Search Card */
        .search-card {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .search-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
        }
        
        input {
            width: 100%;
            padding: 15px;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        
        input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .search-btn {
            grid-column: 1 / -1;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 18px;
            border-radius: 10px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .search-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        
        /* Results Section */
        .results-section {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .student-info {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
            border-left: 5px solid #667eea;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            padding: 10px 0;
        }
        
        .info-label {
            font-weight: 600;
            color: #555;
            margin-bottom: 5px;
        }
        
        .info-value {
            font-size: 18px;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .no-result {
            background: #ffebee;
            color: #c62828;
            padding: 30px;
            border-radius: 10px;
            text-align: center;
            border-left: 5px solid #c62828;
        }
        
        /* Classroom Layout */
        .classroom-layout {
            border: 3px solid #34495e;
            padding: 25px;
            border-radius: 15px;
            background: #f8f9fa;
            margin-top: 25px;
        }
        
        .teacher-desk {
            background: #8B4513;
            color: white;
            text-align: center;
            padding: 20px;
            margin-bottom: 25px;
            border-radius: 10px;
            font-weight: bold;
            font-size: 18px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .seating-grid {
            display: table;
            border-spacing: 10px;
            margin: 0 auto;
        }
        
        .grid-header, .seat-row {
            display: table-row;
        }
        
        .column-header, .row-header, .seat {
            display: table-cell;
            padding: 12px;
            text-align: center;
            vertical-align: middle;
            min-width: 100px;
            height: 80px;
        }
        
        .column-header, .row-header {
            background: #34495e;
            color: white;
            font-weight: bold;
            border-radius: 8px;
            font-size: 14px;
        }
        
        .seat {
            border: 2px solid #dee2e6;
            border-radius: 10px;
            background: white;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
        }
        
        .seat:hover {
            transform: scale(1.05);
            box-shadow: 0 6px 12px rgba(0,0,0,0.15);
        }
        
        .available {
            background: #d4edda;
            border-color: #c3e6cb;
        }
        
        .occupied {
            background: #fff3cd;
            border-color: #ffeaa7;
        }
        
        .current-student {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: #5a6fd8;
            font-weight: bold;
            box-shadow: 0 0 20px rgba(102, 126, 234, 0.5);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }
        
        .empty.corner {
            background: transparent;
            border: none;
        }
        
        .seat-number {
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 5px;
            color: #666;
        }
        
        .current-student .seat-number {
            color: white;
        }
        
        .roll-no {
            font-size: 11px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        /* Layout Key */
        .layout-key {
            display: flex;
            justify-content: center;
            gap: 25px;
            margin-top: 25px;
            flex-wrap: wrap;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .key-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 500;
        }
        
        .key-color {
            width: 25px;
            height: 25px;
            border-radius: 5px;
            border: 2px solid #ddd;
        }
        
        /* Admin Link */
        .admin-link {
            text-align: center;
            margin-top: 30px;
        }
        
        .admin-link a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            padding: 10px 20px;
            border: 2px solid white;
            border-radius: 25px;
            transition: all 0.3s ease;
        }
        
        .admin-link a:hover {
            background: white;
            color: #667eea;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .search-card {
                padding: 20px;
            }
            
            .search-form {
                grid-template-columns: 1fr;
            }
            
            .seating-grid {
                transform: scale(0.8);
                transform-origin: top center;
            }
            
            .header h1 {
                font-size: 2em;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>🎓 SeatMaster</h1>
            <p>Find Your Exam Seating Arrangement</p>
        </div>
        
        <!-- Search Form -->
        <div class="search-card">
            <h2 style="text-align: center; margin-bottom: 30px; color: #2c3e50;">🔍 Search Your Seat</h2>
            <form method="POST">
                <div class="search-form">
                    <div class="form-group">
                        <label for="department">Department</label>
                        <input type="text" id="department" name="department" placeholder="e.g., AD, IT, CS" required 
                               value="<?= htmlspecialchars($_POST['department'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="semester">Semester</label>
                        <input type="text" id="semester" name="semester" placeholder="e.g., 3, 5, 7" required 
                               value="<?= htmlspecialchars($_POST['semester'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="roll_no">Roll Number</label>
                        <input type="text" id="roll_no" name="roll_no" placeholder="e.g., S3AD1" required 
                               value="<?= htmlspecialchars($_POST['roll_no'] ?? '') ?>">
                    </div>
                </div>
                <button type="submit" name="search" class="search-btn">🚀 Find My Seat</button>
            </form>
        </div>
        
        <!-- Results -->
        <?php if ($search_performed): ?>
            <div class="results-section">
                <?php if ($student_info): ?>
                    <!-- Student Information -->
                    <div class="student-info">
                        <h3 style="color: #2c3e50; margin-bottom: 20px;">✅ Student Details Found</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">Roll Number</div>
                                <div class="info-value"><?= htmlspecialchars($student_info['roll_no']) ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Department</div>
                                <div class="info-value"><?= htmlspecialchars($student_info['department']) ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Semester</div>
                                <div class="info-value"><?= htmlspecialchars($student_info['semester']) ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Room Number</div>
                                <div class="info-value"><?= htmlspecialchars($student_info['room_number']) ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Seat Position</div>
                                <div class="info-value">
                                    Row <?= htmlspecialchars($student_info['seat_row']) ?>, 
                                    Column <?= htmlspecialchars($student_info['seat_column']) ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Seat Number</div>
                                <div class="info-value"><?= htmlspecialchars($student_info['seat_number']) ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Subject Code</div>
                                <div class="info-value"><?= htmlspecialchars($student_info['subject_code']) ?></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Classroom Layout -->
                    <?php if ($classroom_layout): ?>
                        <?= $classroom_layout ?>
                        
                        <!-- Layout Key -->
                        <div class="layout-key">
                            <div class="key-item">
                                <div class="key-color" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);"></div>
                                <span>Your Seat</span>
                            </div>
                            <div class="key-item">
                                <div class="key-color" style="background: #fff3cd;"></div>
                                <span>Occupied Seat</span>
                            </div>
                            <div class="key-item">
                                <div class="key-color" style="background: #d4edda;"></div>
                                <span>Available Seat</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <div class="no-result">
                        <h3>❌ Seat Not Found</h3>
                        <p style="margin-top: 10px;">We couldn't find your seating arrangement with the provided details.</p>
                        <p>Please check your Department, Semester, and Roll Number, and try again.</p>
                        <p style="margin-top: 15px; font-size: 14px; color: #666;">
                            If you believe this is an error, please contact your department administration.
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <!-- Admin Link -->
        <div class="admin-link">
            <a href="login.php">🔐 Admin Login</a>
        </div>
    </div>
</body>
</html>