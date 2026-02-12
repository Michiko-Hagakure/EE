-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3307
-- Generation Time: Sep 05, 2025 at 08:09 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `lgu_energy_g2`
--

-- --------------------------------------------------------

--
-- Table structure for table `efficiency_programs`
--

CREATE TABLE `efficiency_programs` (
  `program_id` int(11) NOT NULL,
  `program_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `energy_saving_tips`
--

CREATE TABLE `energy_saving_tips` (
  `tip_id` int(11) NOT NULL,
  `category` varchar(100) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `estimated_kwh_savings_per_month` decimal(10,2) DEFAULT NULL,
  `estimated_php_savings_per_month` decimal(10,2) DEFAULT NULL,
  `icon_class` varchar(50) DEFAULT 'fa-lightbulb'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `energy_saving_tips`
--

INSERT INTO `energy_saving_tips` (`tip_id`, `category`, `title`, `description`, `estimated_kwh_savings_per_month`, `estimated_php_savings_per_month`, `icon_class`) VALUES
(1, 'Lighting', 'Switch to LED Lighting', 'Replace old incandescent or CFL bulbs with energy-efficient LED bulbs. They use up to 90% less energy and last much longer.', 20.00, 240.00, 'fa-lightbulb'),
(2, 'Behavioral', 'Unplug Phantom Loads', 'Many electronics consume power even when turned off (phantom load). Unplug chargers, TVs, and computers when not in use or use power strips.', 10.00, 120.00, 'fa-plug'),
(3, 'HVAC', 'Optimize AC Thermostat', 'Set your air conditioner thermostat to a comfortable yet energy-efficient temperature, ideally between 24-26°C (75-79°F). Each degree lower increases energy use significantly.', 30.00, 360.00, 'fa-thermometer-half'),
(4, 'Building Envelope', 'Seal Air Leaks', 'Check for drafts around windows, doors, and electrical outlets. Use caulk or weatherstripping to seal leaks and prevent conditioned air from escaping.', 15.00, 180.00, 'fa-wind'),
(5, 'Appliances', 'Use Cold Water for Laundry', 'Heating water accounts for a significant portion of laundry energy. Washing clothes in cold water can save a lot of energy.', 8.00, 96.00, 'fa-snowflake'),
(6, 'Appliances', 'Maintain Refrigerator Coils', 'Keep your refrigerator coils clean for optimal efficiency. Dusty coils make the compressor work harder.', 5.00, 60.00, 'fa-compress');

-- --------------------------------------------------------

--
-- Table structure for table `resident_energy_audits`
--

CREATE TABLE `resident_energy_audits` (
  `audit_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `submission_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `house_type` enum('Apartment','Bungalow','Two-Storey','Boarding House') NOT NULL,
  `num_rooms` varchar(10) NOT NULL,
  `main_wall_type` enum('Concrete','Wood','Mixed') NOT NULL,
  `roof_type` enum('GI Sheet','Tile','Concrete','Nipa') NOT NULL,
  `unplug_devices` tinyint(1) NOT NULL,
  `use_led` tinyint(1) NOT NULL,
  `use_aircon_night` tinyint(1) NOT NULL,
  `laundry_cold_water_use` tinyint(1) NOT NULL,
  `appliances_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `resident_energy_audits`
--

INSERT INTO `resident_energy_audits` (`audit_id`, `user_id`, `submission_date`, `house_type`, `num_rooms`, `main_wall_type`, `roof_type`, `unplug_devices`, `use_led`, `use_aircon_night`, `laundry_cold_water_use`, `appliances_data`) VALUES
(0, 82, '2025-08-05 13:22:26', 'Apartment', '1', 'Concrete', 'GI Sheet', 0, 0, 0, 0, '[{\"type\":\"Laptop\",\"quantity\":\"3\",\"hours\":\"2\"}]'),
(0, 82, '2025-08-05 13:25:11', 'Apartment', '1', 'Concrete', 'GI Sheet', 0, 0, 0, 0, '[{\"type\":\"Rice Cooker\",\"quantity\":\"1\",\"hours\":\"9\"},{\"type\":\"Microwave\",\"quantity\":\"5\",\"hours\":\"6\"}]'),
(0, 82, '2025-09-05 13:32:29', 'Bungalow', '1', 'Wood', 'Tile', 0, 0, 0, 0, '[{\"type\":\"Electric Fan\",\"quantity\":\"2\",\"hours\":\"11\"}]'),
(0, 82, '2025-09-05 13:37:57', 'Two-Storey', '2-3', 'Concrete', 'GI Sheet', 1, 0, 0, 0, '[{\"type\":\"Electric Fan\",\"quantity\":\"3\",\"hours\":\"6\"},{\"type\":\"Rice Cooker\",\"quantity\":\"1\",\"hours\":\"0.5\"},{\"type\":\"Washing Machine\",\"quantity\":\"1\",\"hours\":\"2\"},{\"type\":\"Plantsa (Flat Iron)\",\"quantity\":\"1\",\"hours\":\"0.5\"},{\"type\":\"TV\",\"quantity\":\"2\",\"hours\":\"4\"},{\"type\":\"Laptop\",\"quantity\":\"1\",\"hours\":\"3\"},{\"type\":\"WiFi Router\",\"quantity\":\"2\",\"hours\":\"6\"},{\"type\":\"Lights (Incandescent)\",\"quantity\":\"3\",\"hours\":\"2\"}]'),
(0, 88, '2025-09-05 14:07:35', 'Bungalow', '1', 'Concrete', 'GI Sheet', 1, 1, 0, 1, '[{\"type\":\"Electric Fan\",\"quantity\":\"1\",\"hours\":\"0.5\"}]');

-- --------------------------------------------------------

--
-- Table structure for table `seminars`
--

CREATE TABLE `seminars` (
  `seminar_id` int(11) NOT NULL,
  `seminar_title` varchar(255) NOT NULL,
  `seminar_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `description` text NOT NULL,
  `location` varchar(255) NOT NULL,
  `target_area` int(11) NOT NULL,
  `attachments_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `seminars`
--

INSERT INTO `seminars` (`seminar_id`, `seminar_title`, `seminar_date`, `start_time`, `end_time`, `description`, `location`, `target_area`, `attachments_path`, `created_at`) VALUES
(6, 'w', '2025-09-05', '22:35:00', '14:35:00', 'ww', 'ww', 0, NULL, '2025-09-05 14:36:10');

-- --------------------------------------------------------

--
-- Table structure for table `seminar_participants`
--

CREATE TABLE `seminar_participants` (
  `id` int(11) NOT NULL,
  `seminar_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_attended` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `seminar_participants`
--

INSERT INTO `seminar_participants` (`id`, `seminar_id`, `user_id`, `joined_at`, `is_attended`) VALUES
(1, 6, 89, '2025-09-05 14:36:15', 1);

-- --------------------------------------------------------

--
-- Table structure for table `seminar_videos`
--

CREATE TABLE `seminar_videos` (
  `video_id` int(11) NOT NULL,
  `video_title` varchar(255) NOT NULL,
  `video_url` text DEFAULT NULL,
  `video_path` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `target_area` int(11) NOT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `seminar_videos`
--

INSERT INTO `seminar_videos` (`video_id`, `video_title`, `video_url`, `video_path`, `description`, `target_area`, `uploaded_at`) VALUES
(1, 'w', 'https://www.youtube.com/watch?v=rWaAUpDtbv8&amp;list=RDrWaAUpDtbv8&amp;start_radio=1', NULL, 'w', 0, '2025-09-05 15:15:06'),
(2, 'yo', NULL, 'uploads/videos/68bb13838ceb5-DAY1.mp4', 'wib', 0, '2025-09-05 16:44:51');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `first_name` varchar(255) NOT NULL,
  `middle_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) NOT NULL,
  `suffix` varchar(255) DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `sex` varchar(50) NOT NULL,
  `civil_status` varchar(50) NOT NULL,
  `email` varchar(255) NOT NULL,
  `contact_number` bigint(20) NOT NULL,
  `facebook_link` varchar(255) NOT NULL,
  `house_number` varchar(255) NOT NULL,
  `street` varchar(255) NOT NULL,
  `area` varchar(255) NOT NULL,
  `religion` varchar(255) NOT NULL,
  `driver_license_attachment` varchar(255) DEFAULT NULL,
  `voters_id_attachment` varchar(255) DEFAULT NULL,
  `postal_id_attachment` varchar(255) DEFAULT NULL,
  `barangay_id_attachment` varchar(255) DEFAULT NULL,
  `meralco_bill_attachment` varchar(255) DEFAULT NULL,
  `maynilad_bill_attachment` varchar(255) DEFAULT NULL,
  `other_proof_of_residency_attachment` varchar(255) DEFAULT NULL,
  `other_proof_of_residency_type` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `user_role` varchar(50) NOT NULL DEFAULT 'resident',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(50) NOT NULL DEFAULT 'pending',
  `password_token` varchar(255) DEFAULT NULL,
  `token_expiry` datetime DEFAULT NULL,
  `bar_code` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `first_name`, `middle_name`, `last_name`, `suffix`, `birthdate`, `sex`, `civil_status`, `email`, `contact_number`, `facebook_link`, `house_number`, `street`, `area`, `religion`, `driver_license_attachment`, `voters_id_attachment`, `postal_id_attachment`, `barangay_id_attachment`, `meralco_bill_attachment`, `maynilad_bill_attachment`, `other_proof_of_residency_attachment`, `other_proof_of_residency_type`, `password`, `user_role`, `created_at`, `status`, `password_token`, `token_expiry`, `bar_code`) VALUES
(28, 'Admin', NULL, 'Admin', NULL, NULL, 'Male', 'Single', 'admin@gmail.com', 1234567890, '', '', 'Lily', 'Area 1', 'NCR', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '$2y$10$VqIV/Y7Cf62dO4eojIKwdOLURvn68f/5PAwK7YIR9tKLfb5uy9cJq', 'admin', '2025-08-16 06:51:24', 'approved', NULL, NULL, NULL),
(82, 'Sofia Lorraine', 'Baustisa', 'Signo', 'III', '2003-09-21', 'Female', 'Single', 'piyasigno@gmail.com', 9085919898, 'https://www.facebook.com/itsyaaapi', '21', 'Lily St', 'AREA 4', 'BORN AGAIN CHRISTIAN', NULL, NULL, NULL, NULL, '68b72ff7ab7d1.jpg', NULL, NULL, '', '$2y$10$.M4HvdDqfCJpkbZnwtggxOw1cz5MrK6bPj.wIz0/BVxOddhlBm/TK', 'resident', '2025-09-02 17:57:11', 'approved', NULL, NULL, 'BCMlUwN'),
(88, 'jhales arlick', 'arizo', 'santiago', '', '2002-12-09', 'Male', 'Single', 'jeylzuayanokoji@gmail.com', 9303207238, 'https://www.facebook.com/itsjahles', 'block 20', 'lily street', 'AREA 1', 'BORN AGAIN CHRISTIAN', NULL, NULL, NULL, '68baee0ed7c8e.jpg', NULL, NULL, NULL, '', '$2y$10$e90goS3FEjIfeX2IRaWZMeG8kRlR5.w.WwI122cVk6kaie2B5Co1G', 'resident', '2025-09-05 14:05:02', 'approved', NULL, NULL, 'BC2rNVZ'),
(89, 'ariel', 'arizo', 'santiago', '', '2002-12-09', 'Male', 'Single', 'arielsantiago1274@gmail.com', 9525214582, 'https://www.facebook.com/itsjahles', 'block 20', 'lily street', 'AREA 1', 'ATHEIST', '68baf03801275.jpg', NULL, NULL, NULL, NULL, NULL, NULL, '', '$2y$10$DAbo53wVQHlS1B6j/HGiqOlQZrgQddfYZhgxL9OBiftRrpqKW3cxe', 'resident', '2025-09-05 14:14:16', 'approved', NULL, NULL, 'BCWX01D');

-- --------------------------------------------------------

--
-- Table structure for table `user_compliance_submissions`
--

CREATE TABLE `user_compliance_submissions` (
  `submission_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `submission_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `compliance_status` varchar(50) DEFAULT 'pending',
  `submission_details` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_electricity_readings`
--

CREATE TABLE `user_electricity_readings` (
  `reading_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `meter_reading` decimal(10,2) NOT NULL,
  `bill_amount` decimal(10,2) NOT NULL,
  `reading_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_electricity_readings`
--

INSERT INTO `user_electricity_readings` (`reading_id`, `user_id`, `meter_reading`, `bill_amount`, `reading_date`, `created_at`) VALUES
(0, 82, 33.00, 33.00, '2025-08-05', '2025-09-04 20:43:59');

-- --------------------------------------------------------

--
-- Table structure for table `user_energy_data`
--

CREATE TABLE `user_energy_data` (
  `record_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `billing_period_start` date NOT NULL,
  `billing_period_end` date NOT NULL,
  `total_bill_amount` decimal(10,2) NOT NULL,
  `total_energy_kwh` decimal(10,2) NOT NULL,
  `refrigeration_hours` int(11) DEFAULT NULL,
  `refrigeration_kwh` decimal(10,2) DEFAULT NULL,
  `heating_cooling_hours` int(11) DEFAULT NULL,
  `heating_cooling_kwh` decimal(10,2) DEFAULT NULL,
  `entertainment_hours` int(11) DEFAULT NULL,
  `entertainment_kwh` decimal(10,2) DEFAULT NULL,
  `other_description` text DEFAULT NULL,
  `other_kwh` decimal(10,2) DEFAULT NULL,
  `comments` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_feedback`
--

CREATE TABLE `user_feedback` (
  `feedback_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `feedback_text` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_read` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_seminars`
--

CREATE TABLE `user_seminars` (
  `user_seminar_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `seminar_id` int(11) NOT NULL,
  `registration_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `attendance_status` enum('registered','attended','absent') DEFAULT 'registered'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `video_comments`
--

CREATE TABLE `video_comments` (
  `comment_id` int(11) NOT NULL,
  `video_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `comment_text` text NOT NULL,
  `commented_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `video_comments`
--

INSERT INTO `video_comments` (`comment_id`, `video_id`, `user_id`, `comment_text`, `commented_at`) VALUES
(1, 1, 89, 'hi', '2025-09-05 15:48:17'),
(2, 1, 89, 'w', '2025-09-05 16:15:07'),
(3, 1, 89, 'fiang', '2025-09-05 16:25:51'),
(4, 2, 89, 'hi', '2025-09-05 16:45:19');

-- --------------------------------------------------------

--
-- Table structure for table `video_likes`
--

CREATE TABLE `video_likes` (
  `like_id` int(11) NOT NULL,
  `video_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `liked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `video_likes`
--

INSERT INTO `video_likes` (`like_id`, `video_id`, `user_id`, `liked_at`) VALUES
(1, 1, 89, '2025-09-05 15:48:14'),
(2, 2, 89, '2025-09-05 16:45:09');

-- --------------------------------------------------------

--
-- Table structure for table `video_views`
--

CREATE TABLE `video_views` (
  `view_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `video_id` int(11) NOT NULL,
  `viewed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `video_views`
--

INSERT INTO `video_views` (`view_id`, `user_id`, `video_id`, `viewed_at`) VALUES
(1, 89, 1, '2025-09-05 15:34:07'),
(2, 89, 2, '2025-09-05 16:44:59');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `seminars`
--
ALTER TABLE `seminars`
  ADD PRIMARY KEY (`seminar_id`);

--
-- Indexes for table `seminar_participants`
--
ALTER TABLE `seminar_participants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_participant` (`seminar_id`,`user_id`),
  ADD KEY `fk_seminar_participants_user_id` (`user_id`);

--
-- Indexes for table `seminar_videos`
--
ALTER TABLE `seminar_videos`
  ADD PRIMARY KEY (`video_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `bar_code` (`bar_code`);

--
-- Indexes for table `user_electricity_readings`
--
ALTER TABLE `user_electricity_readings`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `video_comments`
--
ALTER TABLE `video_comments`
  ADD PRIMARY KEY (`comment_id`),
  ADD KEY `video_id` (`video_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `video_likes`
--
ALTER TABLE `video_likes`
  ADD PRIMARY KEY (`like_id`),
  ADD UNIQUE KEY `video_id` (`video_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `video_views`
--
ALTER TABLE `video_views`
  ADD PRIMARY KEY (`view_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `video_id` (`video_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `seminars`
--
ALTER TABLE `seminars`
  MODIFY `seminar_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `seminar_participants`
--
ALTER TABLE `seminar_participants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `seminar_videos`
--
ALTER TABLE `seminar_videos`
  MODIFY `video_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=90;

--
-- AUTO_INCREMENT for table `video_comments`
--
ALTER TABLE `video_comments`
  MODIFY `comment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `video_likes`
--
ALTER TABLE `video_likes`
  MODIFY `like_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `video_views`
--
ALTER TABLE `video_views`
  MODIFY `view_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `seminar_participants`
--
ALTER TABLE `seminar_participants`
  ADD CONSTRAINT `fk_seminar_participants_seminar_id` FOREIGN KEY (`seminar_id`) REFERENCES `seminars` (`seminar_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_seminar_participants_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `video_comments`
--
ALTER TABLE `video_comments`
  ADD CONSTRAINT `video_comments_ibfk_1` FOREIGN KEY (`video_id`) REFERENCES `seminar_videos` (`video_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `video_comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `video_likes`
--
ALTER TABLE `video_likes`
  ADD CONSTRAINT `video_likes_ibfk_1` FOREIGN KEY (`video_id`) REFERENCES `seminar_videos` (`video_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `video_likes_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `video_views`
--
ALTER TABLE `video_views`
  ADD CONSTRAINT `video_views_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `video_views_ibfk_2` FOREIGN KEY (`video_id`) REFERENCES `seminar_videos` (`video_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
