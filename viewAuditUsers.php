<?php
    session_cache_expire(30);
    session_start();

    require_once('include/auth.php');

    $loggedIn = isset($_SESSION['_id']);
    $accessLevel = $loggedIn ? (int)($_SESSION['access_level'] ?? 0) : 0;
    $userID = $loggedIn ? $_SESSION['_id'] : null;

    // Only logged-in users may access the user audit page.
    if (!$loggedIn || $accessLevel < 1 || $accessLevel > 3) {
        header('Location: index.php');
        exit();
    }

    // The only valid roles in this system are:
    // 1 = Team Member, 2 = Food Scheduler, 3 = Admin.
    $roleNames = [
        1 => 'Team Member',
        2 => 'Food Scheduler',
        3 => 'Admin'
    ];

    require_once('database/dbinfo.php');
    require_once('database/dbPersons.php');
    $con = connect();
?>
    
<!DOCTYPE html>
<html>
<head>
    <?php require_once('universal.inc') ?>
    <title>Audit Users | CCDA</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        pageheader {
            margin-top: 3rem;
            display: flex; justify-content: center; align-items: center;
        }
        .title {
            text-align: center;
            height: 3.5rem;
            width:auto;
            font-size: 2rem;
            font-weight: 600;
            color: var(--secondary-accent-color);
            padding-top: .4rem;
            border-radius: 10px;
            background-color: #ffffffee;
        }
        .report-container {
            max-width: 1100px;
            margin: 0 auto 4rem auto;
            padding: 1rem;
        }
        .report-section {
            background-color: #D4E7F6;
            /* border: 1px solid var(--shadow-and-border-color); */
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        .report-section h1 {
            font-size: 1.5rem;
            font-weight: 500;
            margin-bottom: 1rem;
            color: var(--secondary-accent-color);
        }
        .report-section h2 {
            font-size: 1.5rem;
            font-weight: 500;
            margin-bottom: 1rem;
            color: var(--secondary-accent-color);
        }
        .table-wrapper {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            box-sizing: border-box;
        }
        .report-table {
            width: 100%;
            min-width: 760px;
            table-layout: fixed;
            border-collapse: collapse;
        }
        /* Keep each column inside the table instead of letting long text
           force the table wider than the blue section. */
        .report-table th:nth-child(1),
        .report-table td:nth-child(1) { width: 18%; }
        .report-table th:nth-child(2),
        .report-table td:nth-child(2) { width: 12%; }
        .report-table th:nth-child(3),
        .report-table td:nth-child(3) { width: 13%; }
        .report-table th:nth-child(4),
        .report-table td:nth-child(4) { width: 23%; }
        .report-table th:nth-child(5),
        .report-table td:nth-child(5) { width: 16%; }
        .report-table th:nth-child(6),
        .report-table td:nth-child(6) { width: 18%; }

        .report-table th,
        .report-table td {
            box-sizing: border-box;
            padding: 0.75rem 0.65rem;
            text-align: left;
            border-bottom: 1px solid var(--shadow-and-border-color);
            color: var(--page-font-color);
            overflow-wrap: anywhere;
            word-break: normal;
        }
        .report-table th {
            background-color: var(--main-color);
            color: var(--button-font-color);
            font-weight: 500;
            text-align:center;
            position: static; /* Keep the header in the table; do not overlay account rows. */
        }

        /* Center the Modify buttons under the Actions heading */
        .report-table th:nth-child(6),
        .report-table td:nth-child(6) {
            text-align: center;
            vertical-align: middle;
        }

        .report-table td:nth-child(6) .modify-btn {
            display: inline-block;
            margin: 0 auto;
        }

        .report-table tr:hover {
            background-color: rgba(255,255,255,0.05);
        }
        .low-stock-badge {
            display: inline-block;
            background-color: var(--error-toast-background-color);
            color: var(--error-toast-font-color);
            padding: 0.2rem 0.6rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .expired-text {
            color: var(--error-toast-background-color);
            font-weight: 600;
        }
        .chart-wrapper {
            position: relative;
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
        }
        .chart-controls {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        .chart-controls button {
            padding: 0.4rem 1rem;
            border: 2px solid var(--accent-color);
            border-radius: 0.25rem;
            background-color: transparent;
            color: var(--page-font-color);
            cursor: pointer;
            font-weight: 500;
            width: auto;
            font-size: 0.85rem;
        }
        .chart-controls button.active,
        .chart-controls button:hover {
            background-color: var(--accent-color);
            color: var(--button-font-color);
        }
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--inactive-font-color);
        }
        .basket-options {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }
        .basket-row {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .basket-label {
            color: var(--page-font-color);
            width: 160px;
            flex-shrink: 0;
        }
        .basket-qty {
            width: 100px;
            padding: 0.4rem 0.6rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            font-size: 0.9rem;
        }
        .modify-btn {
            max-width: 100%;
            white-space: nowrap;
            padding: 0.5rem 1rem;
            background-color: var(--main-color);
            color: var(--button-font-color);
            border: solid 2px transparent;
            border-radius: 0.25rem;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            width: auto;
        }
        .modify-btn:hover {
            background-color: var(--secondary-accent-color);
            border: solid 2px var(--accent-color);
        }
        @media only screen and (max-width: 768px) {
            pageheader {
                top: 100px;
            }
            .title {
                border-radius: 0;
                background-color: #ffffff;
                width: 100%;
            } 
            .report-table th,
            .report-table td {
                padding: 0.5rem;
                font-size: 0.8rem;
                position: static;
            }
            .report-container {
                padding: 0.5rem;
            }
            .table-wrapper {
                overflow-x: auto;
            }
            .report-section {
                padding: 1rem;
            }
        }
    </style>
</head>
<pageheader>
    <h1 class="title">Audit Users</h1>
</pageheader>
<body>
    <?php require_once('header.php'); ?>
    <main>
        <div class="report-container">
            
            <?php 
                /* display table of accounts with a given status (Active/Inactive/Deleted) */
                $display_accounts_by_status = function($status, $accessLevel) use ($roleNames){
                    echo '
                    <div class="report-section">
                        <h2>'.$status.' User Accounts</h2>
                        <div class="table-wrapper">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Username</th>
                                        <th>First</th>
                                        <th>Last</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody> ';

                            
                                $num_active = 0;
                                $persons = getall_persons();
                                foreach ($persons as $person) {
                                    $personAccessLevel = (int)$person->get_access_level();

                                    // Users can only see accounts at their own level or below:
                                    // Team Member sees Team Members;
                                    // Food Scheduler sees Team Members and Food Schedulers;
                                    // Admin sees all three roles.
                                    if ($person->get_status() == $status &&
                                        isset($roleNames[$personAccessLevel]) &&
                                        $personAccessLevel <= $accessLevel) {
                                        $num_active += 1;

                                        $username = $person->get_id();
                                        if (strlen($username) > 20)
                                            $username = substr($username, 0, 17) . '...';

                                        $first = $person->get_first_name();
                                        if (strlen($first) > 20)
                                            $first = substr($first, 0, 17) . '...';
                                        else if (empty($first))
                                            $first = "  -  ";

                                        $last = $person->get_last_name();
                                        if (strlen($last) > 20)
                                            $last = substr($last, 0, 17) . '...';
                                        else if (empty($last))
                                            $last = "  -  ";

                                        $email = $person->get_email();
                                        if (strlen($email) > 20)
                                            $email = substr($email, 0, 17) . '...';

                                        echo '
                                        <tr>
                                            <td>' . $username . '</td>
                                            <td>' . $first . '</td>
                                            <td>' . $last . '</td>';
                                        if(empty($email))
                                            echo '<td>  -  </td>';
                                        else
                                            echo '<td><a href="mailto:' . $person->get_email() . '" class="text-blue-700 underline">' . $email . '</a></td>';
                                        $roleName = $roleNames[$personAccessLevel];
                                        echo '
                                            <td>' . htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') . '</td>
                                            <td>';

                                        // Only Admins may modify user accounts.
                                        if ($accessLevel >= 3) {
                                            echo '<a href="viewModifyUser.php?id=' .
                                                urlencode((string)$person->get_personId()) .
                                                '" class="text-blue-700 underline"><button type="button" class="modify-btn">Modify</button></a>';
                                        }

                                        echo '</td>
                                        </tr>';
                                    }
                                }
                                if($num_active == 0){
                                    echo '
                                    <tr>
                                        <td colspan="6" class="empty-state">No '.$status.' Accounts</td>
                                    </tr>';
                                }

                    echo '
                                </tbody>
                            </table>
                        </div>
                    </div>';
                            }; ?>

                            <!-- Display Table of accounts for each Status -->
                            <?php 
                            $display_accounts_by_status("Active", $accessLevel);
                            $display_accounts_by_status("Inactive", $accessLevel);
                            // Only Admins can view deleted accounts.
                            if ($accessLevel === 3) {
                                $display_accounts_by_status("Deleted", $accessLevel);
                            }
                            ?>
                            
        </div>
    </main>

</body>
</html>
