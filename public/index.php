<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RFID Attendance Simulation Test</title>
    <!-- Load Tailwind CSS from CDN for styling -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Apply Inter font */
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f7f7f7;
        }
        /* Custom styles for better readability and centering */
        .container {
            max-width: 800px;
        }
    </style>
</head>
<body class="p-6">

    <div class="container mx-auto bg-white p-8 rounded-xl shadow-2xl">
        <h1 class="text-3xl font-extrabold text-blue-800 mb-6 border-b-4 border-blue-500 pb-2">
            CEC RFID Server Test Harness
        </h1>
        <p class="text-gray-600 mb-8">
            This tool simulates an **ESP8266** device sending attendance data to your `public/send_email.php` script via a **POST** request. Use this to verify database logging and email sending.
        </p>

        <div class="space-y-4">
            <!-- Input Fields -->
            <div>
                <label for="rfid_uid" class="block text-sm font-medium text-gray-700">RFID UID (Card ID)</label>
                <!-- IMPORTANT: Use a UID that is known to exist in your rfid_tags table -->
                <input type="text" id="rfid_uid" value="6D301C06" class="mt-1 block w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-blue-500 focus:border-blue-500 text-gray-800" placeholder="e.g., 6D301C06">
                <p class="text-xs text-gray-500 mt-1">
                    *This UID should be linked to a Faculty ID in your `rfid_tags` table.*
                </p>
            </div>
            
            <div>
                <label for="reader_id" class="block text-sm font-medium text-gray-700">Reader ID (Device Location)</label>
                <input type="text" id="reader_id" value="R1001" class="mt-1 block w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-blue-500 focus:border-blue-500 text-gray-800" placeholder="e.g., R1001">
            </div>

            <div>
                <label for="schedule_id" class="block text-sm font-medium text-gray-700">Schedule ID (Class ID)</label>
                <!-- IMPORTANT: Use a Schedule ID that exists in your class_schedules table -->
                <input type="number" id="schedule_id" value="20" class="mt-1 block w-full px-4 py-2 border border-gray-300 rounded-lg shadow-sm focus:ring-blue-500 focus:border-blue-500 text-gray-800" placeholder="e.g., 20">
                <p class="text-xs text-gray-500 mt-1">
                    *This ID corresponds to the class_schedules entry for the class.*
                </p>
            </div>
        </div>

        <!-- Button -->
        <button id="simulateButton" class="w-full mt-8 flex justify-center py-3 px-4 border border-transparent rounded-lg shadow-xl text-lg font-bold text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition duration-150 ease-in-out">
            Simulate RFID Tap & Send Email
        </button>

        <!-- Result Section -->
        <h2 class="text-xl font-bold text-gray-800 mt-10 mb-4 border-b pb-2">Server Response</h2>
        <div id="resultBox" class="bg-gray-100 p-4 rounded-lg text-sm text-gray-700 min-h-[100px] whitespace-pre-wrap">
            Awaiting simulation...
        </div>
    </div>

    <script>
        document.getElementById('simulateButton').addEventListener('click', async function() {
            const rfid_uid = document.getElementById('rfid_uid').value;
            const reader_id = document.getElementById('reader_id').value;
            const schedule_id = document.getElementById('schedule_id').value;
            const resultBox = document.getElementById('resultBox');
            
            // Display loading state
            resultBox.innerHTML = '<p class="text-center text-blue-500 font-semibold">Processing request... Please wait.</p>';

            // Data to be sent (mimicking the ESP8266 POST)
            const formData = new URLSearchParams();
            formData.append('rfid_uid', rfid_uid);
            formData.append('reader_id', reader_id);
            formData.append('schedule_id', schedule_id);

            try {
                // *** UPDATED: Changed path from 'public/send_email.php' to 'send_email.php' ***
                // This assumes index.php and send_email.php are now in the same directory: '.../cec_rfid/public/'
                const response = await fetch('send_email.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded' 
                    },
                    body: formData
                });

                const textResponse = await response.text();
                
                // Attempt to parse JSON, but fall back to raw text if parsing fails
                try {
                    const jsonResponse = JSON.parse(textResponse);
                    
                    if (jsonResponse.status === 'error' || jsonResponse.status === 'warning') {
                        resultBox.className = 'bg-red-100 p-4 rounded-lg text-sm text-red-700 min-h-[100px] whitespace-pre-wrap';
                        resultBox.innerHTML = `STATUS: ${jsonResponse.status.toUpperCase()}\nMESSAGE: ${jsonResponse.message}`;
                    } else {
                        resultBox.className = 'bg-green-100 p-4 rounded-lg text-sm text-green-700 min-h-[100px] whitespace-pre-wrap';
                        resultBox.innerHTML = `STATUS: ${jsonResponse.status.toUpperCase()}\nMESSAGE: ${jsonResponse.message}`;
                    }

                } catch (e) {
                    // If the response is not clean JSON (e.g., PHP warnings/errors were printed before JSON)
                    resultBox.className = 'bg-red-500 p-4 rounded-lg text-sm text-white min-h-[100px] whitespace-pre-wrap';
                    resultBox.innerHTML = 'FATAL RESPONSE ERROR (Check PHP Log/Console):\n' + textResponse;
                }

            } catch (error) {
                resultBox.className = 'bg-red-500 p-4 rounded-lg text-sm text-white min-h-[100px] whitespace-pre-wrap';
                resultBox.innerHTML = `NETWORK ERROR: Could not reach the server endpoint.\nDetails: ${error.message}`;
            }
        });
    </script>

</body>
</html>
