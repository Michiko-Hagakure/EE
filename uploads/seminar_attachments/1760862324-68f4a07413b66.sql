-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Oct 18, 2025 at 07:39 PM
-- Server version: 10.11.14-MariaDB-ubu2204
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ener_nova_capri`
--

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
  `profile_picture_attachment` varchar(255) DEFAULT NULL,
  `cellphone_number` bigint(11) NOT NULL,
  `house_number` varchar(255) NOT NULL,
  `street` varchar(255) NOT NULL,
  `area` varchar(255) NOT NULL,
  `residency_status` enum('Owned','Rented') NOT NULL DEFAULT 'Owned',
  `religion` varchar(255) NOT NULL,
  `meralco_bill_attachment` varchar(255) DEFAULT NULL,
  `rented_proof_attachment` varchar(255) DEFAULT NULL,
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

INSERT INTO `users` (`user_id`, `first_name`, `middle_name`, `last_name`, `suffix`, `birthdate`, `sex`, `civil_status`, `email`, `profile_picture_attachment`, `cellphone_number`, `house_number`, `street`, `area`, `residency_status`, `religion`, `meralco_bill_attachment`, `rented_proof_attachment`, `password`, `user_role`, `created_at`, `status`, `password_token`, `token_expiry`, `bar_code`) VALUES
(82, 'Sofia Lorraine', 'Baustisa', 'Signo', 'kk', '2003-09-21', 'Female', 'Single', 'piyasigno@gmail.com', 'admin_profile_82_68f3379ae33c6.jpg', 9085919898, '21', 'Lily St', 'AREA 4', 'Owned', 'BORN AGAIN CHRISTIAN', '68efb548aabe8.jpg', NULL, '$2y$10$.M4HvdDqfCJpkbZnwtggxOw1cz5MrK6bPj.wIz0/BVxOddhlBm/TK', 'admin', '2025-09-02 17:57:11', 'approved', '27e1c18afafb348a38accd8355a74e7dd82d68b18c223ee1fe135a04c64f7b2c', '2025-09-09 17:25:59', 'BC25ADMIN'),
(88, 'Jhales Arlick', 'Arizo', 'Santiago', '', '2002-12-09', 'Male', 'Single', 'jeylzuayanokoji@gmail.com', 'resident_profile_88_68f3ce632d473.png', 9303207238, 'block 20', 'lily street', 'AREA 1', 'Owned', 'BORN AGAIN CHRISTIAN', '68efb548aabe8.jpg', NULL, '$2y$10$e90goS3FEjIfeX2IRaWZMeG8kRlR5.w.WwI122cVk6kaie2B5Co1G', 'resident', '2025-09-05 14:05:02', 'approved', NULL, NULL, 'BC25TRYA'),
(128, 'Sofia Lorraine', 'Baustisa', 'Signo', 'N/A', '2025-10-19', 'Female', 'Divorced', 'sofiyaloreynnn21@gmail.com', NULL, 9085919898, '2121', 'Lily St', 'AREA 5', 'Owned', 'ROMAN CATHOLIC', '68f3d9bdc0354.jpg', NULL, NULL, 'resident', '2025-10-18 18:17:33', 'pending', '4e33f8cffb811119ffa2afe774bd9102ee6c97a21d6baecd564b2ee1ea9ecd80', '2025-10-19 18:17:45', 'BC25zSPO'),
(129, 'weq', 'ewq', 'ewq', 'N/A', '2025-10-10', 'Male', 'Divorced', 'jhalesarizosantiago@gmail.com', NULL, 9231312312, 'weq', 'ewq', 'AREA 4', 'Owned', 'ROMAN CATHOLIC', '68f3dbcb0eeb5.jpg', NULL, NULL, 'resident', '2025-10-18 18:26:19', 'approved', '062da857c0ceaf491017a7cc4cc74337aa0d4afaa598873b6c24e67e9e670c0c', '2025-10-19 18:26:36', 'BC25DR7N');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `bar_code` (`bar_code`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=130;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
