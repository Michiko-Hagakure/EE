<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Process | EE&CM</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&family=Inter:wght@400;500;600;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        /* Pag-alis ng scroll bar gaya ng sa login.php */
        body, html {
            height: 100%;
            margin: 0;
            font-family: 'Inter', sans-serif;
            overflow: hidden; /* Tinanggal ang scrollbar */
        }

        /* Top Official Banner mula sa login.php */
        .top-official-banner {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 40px;
            background: linear-gradient(to right, #337b26, #d8f687);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .banner-content {
            font-family: 'Merriweather', serif;
            font-size: 1rem;
            font-weight: 700;
            color: #14450e;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .main-wrapper {
            position: relative;
            height: 100vh; /* Fixed height para walang scroll */
            width: 100vw;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #00473e;
            padding-top: 40px;
        }

        /* Background Effects mula sa login.php */
        .media-background {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            z-index: 1;
            filter: brightness(0.7) blur(10px); 
            transform: scale(1.1);
        }

        .media-background img {
            width: 100%; height: 100%;
            object-fit: cover;
            filter: brightness(0.5);
        }

        /* Registration Card - Napanatili ang 900px na laki */
        .registration-card-floating {
            position: relative;
            z-index: 10;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(15px);
            max-width: 900px; /* Napanatiling malapad ang card */
            width: 95%;
            padding: 1.5rem 2.5rem;
            border-radius: 40px;
            border: 3px solid #659800; 
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            opacity: 0;
            zoom: 0.9;
            animation: slideUpFade 0.8s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        @keyframes slideUpFade {
            from { opacity: 0; transform: translateY(50px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .step-box {
            background: rgba(255, 255, 255, 0.5);
            border-radius: 20px;
            padding: 1.5rem;
            border: 1px solid #e2e8f0;
            height: 100%;
            transition: all 0.3s ease;
        }

        .step-box:hover {
            transform: translateY(-5px);
            background: #fff;
            border-color: #337b26;
        }

        .step-icon {
            width: 3.5rem; 
            height: 3.5rem;
            border-radius: 50%;
            background: linear-gradient(135deg, #0f4d0e, #3aab09);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 10px 15px -3px rgba(15, 77, 14, 0.3);
        }

        .proceed-button {
            background: linear-gradient(135deg, #0f4d0e, #3aab09);
            color: #ffffff;
            border-radius: 16px;
            font-weight: 800;
            transition: all 0.3s ease;
            text-align: center;
            display: block;
            width: 100%;
            max-width: 400px;
            margin: 0 auto;
            padding: 1rem;
        }

        .proceed-button:hover {
            transform: scale(1.02);
            box-shadow: 0 10px 20px rgba(58, 171, 9, 0.3);
        }

        .divider-icon {
            color: #337b26;
            font-size: 1.5rem;
            align-self: center;
        }

        /* Responsive Safety: Ibabalik ang scroll sa mobile/tablet lang */
        @media (max-width: 1024px) {
            body, html { overflow-y: auto; }
            .main-wrapper { height: auto; min-height: 100vh; padding: 80px 20px; }
            .registration-card-floating { padding: 2rem 1.5rem; }
        }
    </style>
</head>
<body>
    <div class="top-official-banner">
        <div class="banner-content">
            <i class="fas fa-shield-alt"></i> <span>Local Government Unit 1 - Official Authentication Portal</span>
        </div>
    </div>

    <div class="main-wrapper">
        <div class="media-background">
            <img src="nature.jpeg" alt="Portal Background"> 
        </div>

        <div class="registration-card-floating">
            <div class="text-center mb-10">
                <img src="logo.png" alt="Portal Logo" class="h-16 w-auto mx-auto mb-4">
                <h1 class="text-3xl font-[800] text-emerald-900 leading-tight mb-2 uppercase tracking-tight" style="font-family: 'Poppins';">
                    Account Registration <br><span class="text-emerald-600">Simplified Process</span>
                </h1>
                <p class="text-gray-600 font-medium">Your 3-Step Gateway to Barangay Capri | LGU 1 Official Portal</p>
            </div>

            <div class="flex flex-col lg:flex-row justify-between items-stretch gap-6 mb-10">
                <div class="flex-1">
                    <div class="step-box flex flex-col items-center text-center">
                        <div class="step-icon">1</div>
                        <h3 class="text-lg font-bold text-emerald-900 mb-3" style="font-family: 'Merriweather';">Create Account & Submit Proof</h3>
                        <ul class="text-sm text-gray-600 space-y-2 text-left list-disc pl-4">
                            <li>Fill out the registration form.</li>
                            <li>Upload Meralco Bill or valid proof.</li>
                        </ul>
                    </div>
                </div>

                <div class="flex items-center justify-center">
                    <i class="fas fa-chevron-right divider-icon hidden lg:block"></i>
                    <i class="fas fa-chevron-down divider-icon lg:hidden"></i>
                </div>

                <div class="flex-1">
                    <div class="step-box flex flex-col items-center text-center">
                        <div class="step-icon">2</div>
                        <h3 class="text-lg font-bold text-emerald-900 mb-3" style="font-family: 'Merriweather';">Wait for Verification</h3>
                        <p class="text-sm text-gray-600 mb-4">The admin will review your details. You will receive an email once verified.</p>
                        <div class="bg-amber-50 border-l-4 border-amber-500 p-2 text-[11px] text-amber-800 rounded">
                            <i class="fas fa-info-circle mr-1"></i> Dashboard access is limited hanggang verified.
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-center">
                    <i class="fas fa-chevron-right divider-icon hidden lg:block"></i>
                    <i class="fas fa-chevron-down divider-icon lg:hidden"></i>
                </div>

                <div class="flex-1">
                    <div class="step-box flex flex-col items-center text-center">
                        <div class="step-icon">3</div>
                        <h3 class="text-lg font-bold text-emerald-900 mb-3" style="font-family: 'Merriweather';">Full Resident Access</h3>
                        <ul class="text-sm text-gray-600 space-y-2 text-left list-disc pl-4">
                            <li>Login to your new dashboard.</li>
                            <li>Join Energy Efficiency programs.</li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <a href="register.php" class="proceed-button">
                    PROCEED TO REGISTRATION
                </a>
                
                <div class="text-center">
                    <p class="text-sm text-gray-500">
                        Already have an account? <a href="login.php" class="font-bold text-emerald-700 hover:underline">Log in here</a>
                    </p>
                    <a href="index.php" class="inline-block mt-4 text-xs font-bold text-gray-400 hover:text-emerald-600 transition-colors uppercase tracking-widest">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Home
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>