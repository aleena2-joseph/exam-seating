<?php
class PDFSeatingParser {
    
    public function parseText($text) {
        $data = [];
        $lines = explode("\n", $text);
        
        $current_room = '';
        $current_subject = '';
        $current_students = [];
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Extract room number with various patterns
            if (preg_match('/((?:CC|DC|CRC|RS|R|DC)\s*\d+[A-Z]*)/', $line, $room_matches)) {
                if ($current_room && !empty($current_students)) {
                    $data = array_merge($data, $this->processRoomData($current_students, $current_room, $current_subject));
                    $current_students = [];
                }
                $current_room = $room_matches[1];
                $current_subject = ''; // Reset subject when room changes
                continue;
            }
            
            // Extract subject codes
            if (preg_match('/(CET415|CET445|EET435|FTT415|MET415|MET435|MET445|MTT425|MTT435|BTT435)/', $line, $subject_matches)) {
                $current_subject = $subject_matches[1];
                continue;
            }
            
            // Parse student data
            $this->extractStudentsFromLine($line, $current_students);
        }
        
        // Process the last room
        if ($current_room && !empty($current_students)) {
            $data = array_merge($data, $this->processRoomData($current_students, $current_room, $current_subject));
        }
        
        return $data;
    }
    
    private function extractStudentsFromLine($line, &$students) {
        // Remove extra spaces and normalize
        $line = preg_replace('/\s+/', ' ', $line);
        
        // Parse range format: "S3AD1 TO S3AD17"
        if (preg_match('/(S[1-9][A-Z]+\d+)\s+TO\s+(S[1-9][A-Z]+\d+)/', $line, $range_matches)) {
            $range_students = $this->parseStudentRange($range_matches[1], $range_matches[2]);
            $students = array_merge($students, $range_students);
        }
        
        // Parse individual students
        preg_match_all('/(S[1-9][A-Z]+\d+[A-Z]*\d*)/', $line, $individual_matches);
        if (!empty($individual_matches[1])) {
            foreach ($individual_matches[1] as $roll_no) {
                if ($this->isValidRollNo($roll_no)) {
                    $students[] = $roll_no;
                }
            }
        }
    }
    
    private function parseStudentRange($start, $end) {
        $students = [];
        
        // Extract prefix and number parts
        preg_match('/^(S\d+[A-Z]+)(\d+)$/', $start, $start_parts);
        preg_match('/^(S\d+[A-Z]+)(\d+)$/', $end, $end_parts);
        
        if (count($start_parts) === 3 && count($end_parts) === 3) {
            $prefix = $start_parts[1];
            $start_num = (int)$start_parts[2];
            $end_num = (int)$end_parts[2];
            
            for ($i = $start_num; $i <= $end_num; $i++) {
                $students[] = $prefix . str_pad($i, strlen($start_parts[2]), '0', STR_PAD_LEFT);
            }
        }
        
        return $students;
    }
    
    private function processRoomData($students, $room, $subject) {
        $data = [];
        $rows = 6; // Default rows
        $cols = 6; // Default columns
        
        foreach ($students as $index => $roll_no) {
            $row = floor($index / $cols) + 1;
            $col = ($index % $cols) + 1;
            $seat_number = $index + 1;
            
            $dept_sem = $this->extractDepartmentSemester($roll_no);
            
            $data[] = [
                'roll_no' => $roll_no,
                'department' => $dept_sem['department'],
                'semester' => $dept_sem['semester'],
                'room_number' => $room,
                'seat_row' => $row,
                'seat_column' => $col,
                'seat_number' => $seat_number,
                'subject_code' => $subject
            ];
        }
        
        return $data;
    }
    
    private function extractDepartmentSemester($roll_no) {
        preg_match('/^S(\d+)/', $roll_no, $sem_match);
        $semester = $sem_match[1] ?? '';
        
        preg_match('/^S\d+([A-Z]+)/', $roll_no, $dept_match);
        $department = $dept_match[1] ?? '';
        
        return [
            'semester' => $semester,
            'department' => $department
        ];
    }
    
    private function isValidRollNo($roll_no) {
        return preg_match('/^S[1-9][A-Z]+\d+[A-Z]*\d*$/', $roll_no);
    }
}

// PDF Text Extraction Functions
function extractTextFromPDF($pdf_path) {
    $pdftotext_path = __DIR__ . '/pdftotext.exe';
    $output_file = __DIR__ . '/extracted_text.txt';
    
    // Check if pdftotext exists
    if (file_exists($pdftotext_path)) {
        $command = '"' . $pdftotext_path . '" -layout "' . $pdf_path . '" "' . $output_file . '"';
        exec($command, $output, $return_var);
        
        if (file_exists($output_file)) {
            $text = file_get_contents($output_file);
            unlink($output_file);
            return $text;
        }
    }
    
    return false;
}

function extractTextFromPDFFallback() {
    // Comprehensive sample data based on your PDF format
    return "AUTONOMOUS 14.10.2025 AN SERIES EXAM S1/S3/S5/S7 TOTAL 3210
SEATING ARRANGEMENTS - NOTICE BOARD

1 CC 209
S3AD S3AD1 TO S3AD17 17
S5IT S5IT1 TO S5IT12 12
CET415 S7CSA62 S7CSA53 S7CSA30 S7CSA38 S7CSA65 S7CSA15 S7CSA70 S7CSA56 46
S7CSB50 S7CSC66 S7CSC55 S7CSC52 S7CSC42 S7CSC40 S7CSC27 S7CSC19 S7CSC50

2 CC 207
S3AD S3AD18 TO S3AD35 18
S5IT S5IT13 TO S5IT24 12
CET415 S7CSC68 S7ECA4 S7ECA42 S7ECA16 S7ECA39 S7ECA29 S7ECA22 S7ECA56 48
S7EE34 S7FT32 S7FT21 S7FT20 S7FT23 S7FT15 S7FT27 S7FT24 S7FT28 S7TT40

3 CC 206
S3AD S3AD36 TO S3AD53 18
S5IT S5IT25 TO S5IT35 11
S5FT S5FT1 1
CET415 S7TI3 S7T19 S7TI38 S7TI7 S7TI8 S7MA10 48
S7ME25 S7ME20 S7ME18
CET445 S7CHI3 S7CSA52 S7CSA50 S7CSA61
S7CSA27 S7CSA41 S7CSA25 S7CSA67
S7CSA51";
}
?>