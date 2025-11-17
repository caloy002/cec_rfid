<!-- header.php -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Management</title>
    
    <!-- External CSS Links -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="styles.css" rel="stylesheet" /> <!-- External CSS file -->

    <!-- Internal CSS for specific styles (Optional, can be moved to styles.css) -->
    <style>
        body {
            font-family: "Poppins", sans-serif;
            background-color: #f8f9fa;
        }
        .menu-bar {
            background-color: #333;
            padding: 10px;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .menu-bar h4 {
            margin: 0;
        }
        .menu-bar .menu-icon {
            font-size: 24px;
            cursor: pointer;
        }
        .main-content {
            margin-top: 60px;
        }
    </style>
</head>
<body>
<!-- Header section -->
<header>
    <div class="d-flex align-items-center">
        <img src="logo1.png" alt="CEC Logo" />
        <img src="logo2.png" alt="University Logo" class="ms-2" />
    </div>
    <div class="user">
        <i class="fas fa-user-circle fa-2x"></i> User
    </div>
</header>
