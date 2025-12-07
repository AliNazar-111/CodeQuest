<?php
// Get current page
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
?>

<nav class="main-navigation">
    <div class="nav-container">
        <a href="dashboard.php" class="nav-logo">
            <span class="logo-icon">🚀</span> CodeQuest
        </a>
        
        <div class="nav-links">
            <a href="dashboard.php" class="nav-link <?php echo $currentPage === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-home"></i> Dashboard
            </a>
            <a href="coding.php" class="nav-link <?php echo $currentPage === 'coding' ? 'active' : ''; ?>">
                <i class="fas fa-code"></i> Learn & Practice
            </a>
            <a href="compiler.php" class="nav-link <?php echo $currentPage === 'compiler' ? 'active' : ''; ?>">
                <i class="fas fa-play"></i> Compiler
            </a>
            <a href="quiz.php" class="nav-link <?php echo $currentPage === 'quiz' ? 'active' : ''; ?>">
                <i class="fas fa-brain"></i> Quizzes
            </a>
            <a href="progress.php" class="nav-link <?php echo $currentPage === 'progress' ? 'active' : ''; ?>">
                <i class="fas fa-chart-line"></i> Progress
            </a>
            <a href="leaderboard.php" class="nav-link <?php echo $currentPage === 'leaderboard' ? 'active' : ''; ?>">
                <i class="fas fa-trophy"></i> Leaderboard
            </a>
        </div>
        
        <div class="nav-user">
            <div class="user-avatar">
                <?php echo strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)); ?>
            </div>
            <div class="user-dropdown">
                <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </div>
</nav>

<style>
.main-navigation {
    background: var(--white);
    border-bottom: 1px solid var(--gray-200);
    padding: 1rem 0;
    position: sticky;
    top: 0;
    z-index: 100;
    box-shadow: var(--shadow-sm);
}

.nav-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 2rem;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.nav-logo {
    display: flex;
    align-items: center;
    text-decoration: none;
    font-weight: 800;
    font-size: 1.25rem;
    background: var(--primary-gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.logo-icon {
    margin-right: 0.5rem;
    font-size: 1.5rem;
}

.nav-links {
    display: flex;
    gap: 2rem;
    align-items: center;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.75rem 1rem;
    text-decoration: none;
    color: var(--gray-600);
    font-weight: 500;
    border-radius: var(--radius-lg);
    transition: var(--transition);
}

.nav-link:hover {
    color: var(--primary);
    background: var(--primary-light);
}

.nav-link.active {
    color: var(--primary);
    background: var(--primary-light);
}

.nav-user {
    position: relative;
}

.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--primary-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--white);
    font-weight: 600;
    cursor: pointer;
}

.user-dropdown {
    position: absolute;
    top: 100%;
    right: 0;
    background: var(--white);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-lg);
    min-width: 200px;
    padding: 0.5rem 0;
    display: none;
    margin-top: 0.5rem;
}

.user-dropdown a {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    color: var(--gray-700);
    text-decoration: none;
    transition: var(--transition);
}

.user-dropdown a:hover {
    background: var(--gray-50);
}

.nav-user:hover .user-dropdown {
    display: block;
}

@media (max-width: 768px) {
    .nav-container {
        padding: 0 1rem;
    }
    
    .nav-links {
        gap: 1rem;
    }
    
    .nav-link span {
        display: none;
    }
}
</style>
