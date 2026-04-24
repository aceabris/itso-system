<?php
// Test page for RFID auto-submit functionality
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test RFID Auto-Submit</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            text-align: center;
            margin: 0;
            padding: 20px;
        }
        .test-section {
            background: #f5f5f5;
            padding: 20px;
            margin: 20px auto;
            border-radius: 8px;
            max-width: 600px;
        }
        input[type="text"] {
            padding: 10px;
            font-size: 16px;
            width: 300px;
            margin: 10px;
        }
        button {
            padding: 10px 20px;
            font-size: 16px;
            background-color: #4CAF50;
            color: white;
            border: none;
            cursor: pointer;
            margin: 5px;
        }
        .rfid-sim {
            background: #e8f5e8;
            border: 2px solid #4CAF50;
        }
    </style>
</head>
<body>
    <h1>Test RFID Auto-Submit Functionality</h1>

    <div class="test-section">
        <h2>Manual Test Input</h2>
        <p>Type more than 5 characters to test auto-submit:</p>
        <form method="post" action="scanner.php">
            <input type="text" name="rfid" id="test-input" placeholder="Type RFID code here">
        </form>
        <p><small>Form should auto-submit when you type more than 5 characters</small></p>
    </div>

    <div class="test-section rfid-sim">
        <h2>RFID Simulation</h2>
        <p>Click buttons to simulate RFID input:</p>
        <button onclick="simulateRFID('123456789')">Simulate RFID: 123456789</button>
        <button onclick="simulateRFID('ABCDEFGHI')">Simulate RFID: ABCDEFGHI</button>
        <button onclick="simulateRFID('0000123456')">Simulate RFID: 0000123456</button>
    </div>

    <div class="test-section">
        <h2>Instructions</h2>
        <ol style="text-align: left; max-width: 400px; margin: 0 auto;">
            <li>Open <a href="scanner.php" target="_blank">scanner.php</a> in another tab</li>
            <li>Try typing in the input field above (should auto-submit >5 chars)</li>
            <li>Use the simulation buttons to test RFID-like input</li>
            <li>Check if scanner.php processes the input automatically</li>
        </ol>
    </div>

    <script>
        // Test the auto-submit logic
        const testInput = document.getElementById('test-input');
        let lastLength = 0;

        // Same logic as scanner.php
        setInterval(() => {
            const currentLength = testInput.value.length;

            // If length suddenly increased and exceeds 5 characters
            if (currentLength > 5 && currentLength > lastLength) {
                console.log('Test input auto-submitting...');
                testInput.form.submit();
            }

            lastLength = currentLength;
        }, 10);

        // Also listen for input event
        testInput.addEventListener('input', () => {
            if (testInput.value.length > 5) {
                console.log('Test input event auto-submitting...');
                testInput.form.submit();
            }
        });

        // RFID simulation function
        function simulateRFID(rfidCode) {
            // Simulate rapid input by setting the value directly
            testInput.value = rfidCode;
            testInput.dispatchEvent(new Event('input', { bubbles: true }));

            console.log('Simulated RFID input:', rfidCode);
        }

        // Focus on input for testing
        testInput.focus();
    </script>
</body>
</html>