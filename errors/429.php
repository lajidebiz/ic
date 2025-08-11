<?php
/**
 * 429 Too Many Requests Error Page
 * EKSU International College Portal
 */

if (!defined('INCLUDED_FROM_PAGE')) {
    session_start();
    require_once '../includes/auth.php';
}

$pageTitle = '429 - Too Many Requests';
$retryAfter = $_GET['retry_after'] ?? 300;

if (!defined('INCLUDED_FROM_PAGE')) {
    include '../includes/header.php';
}
?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="text-center">
                <!-- Error Icon -->
                <div class="mb-4">
                    <i class="fas fa-clock text-warning" style="font-size: 6rem;"></i>
                </div>
                
                <!-- Error Message -->
                <h1 class="display-4 text-warning mb-3">429</h1>
                <h2 class="h4 mb-3">Too Many Requests</h2>
                <p class="lead text-muted mb-4">
                    You have made too many requests in a short period. 
                    Please wait before trying again.
                </p>
                
                <!-- Countdown Timer -->
                <div class="card border-warning mb-4">
                    <div class="card-body">
                        <h5 class="card-title text-warning">
                            <i class="fas fa-hourglass-half"></i> Please Wait
                        </h5>
                        <p class="card-text">
                            You can try again in: <span id="countdown" class="fw-bold text-warning"><?= $retryAfter ?></span> seconds
                        </p>
                        <div class="progress" style="height: 8px;">
                            <div id="progress-bar" class="progress-bar bg-warning" role="progressbar" style="width: 100%"></div>
                        </div>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="d-flex justify-content-center gap-3 flex-wrap">
                    <button id="retry-btn" onclick="location.reload()" class="btn btn-primary" disabled>
                        <i class="fas fa-redo"></i> Try Again
                    </button>
                    <a href="/ic/admin/dashboard.php" class="btn btn-outline-secondary">
                        <i class="fas fa-home"></i> Go to Dashboard
                    </a>
                </div>
                
                <!-- Information -->
                <div class="mt-5">
                    <div class="card border-light">
                        <div class="card-body">
                            <h5 class="card-title">
                                <i class="fas fa-info-circle text-info"></i> Why am I seeing this?
                            </h5>
                            <p class="card-text text-muted">
                                This security measure helps protect our system from abuse and ensures 
                                fair access for all users. Rate limiting prevents automated attacks 
                                and maintains system performance.
                            </p>
                            
                            <div class="row text-center mt-3">
                                <div class="col-md-4">
                                    <i class="fas fa-shield-alt text-success mb-2" style="font-size: 2rem;"></i>
                                    <h6>Security</h6>
                                    <small class="text-muted">Protects against attacks</small>
                                </div>
                                <div class="col-md-4">
                                    <i class="fas fa-tachometer-alt text-primary mb-2" style="font-size: 2rem;"></i>
                                    <h6>Performance</h6>
                                    <small class="text-muted">Maintains system speed</small>
                                </div>
                                <div class="col-md-4">
                                    <i class="fas fa-balance-scale text-warning mb-2" style="font-size: 2rem;"></i>
                                    <h6>Fair Access</h6>
                                    <small class="text-muted">Equal access for all</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.container-fluid {
    min-height: 70vh;
    display: flex;
    align-items: center;
}

.gap-3 {
    gap: 1rem !important;
}

@media (max-width: 576px) {
    .display-4 {
        font-size: 3rem;
    }
    
    .fas.fa-clock {
        font-size: 4rem !important;
    }
}
</style>

<script>
// Countdown timer
let timeLeft = <?= $retryAfter ?>;
const countdownElement = document.getElementById('countdown');
const progressBar = document.getElementById('progress-bar');
const retryBtn = document.getElementById('retry-btn');
const totalTime = timeLeft;

function updateCountdown() {
    if (timeLeft <= 0) {
        countdownElement.textContent = '0';
        progressBar.style.width = '0%';
        retryBtn.disabled = false;
        retryBtn.classList.remove('btn-primary');
        retryBtn.classList.add('btn-success');
        retryBtn.innerHTML = '<i class="fas fa-check"></i> Ready to Try Again';
        return;
    }
    
    countdownElement.textContent = timeLeft;
    const progressPercent = (timeLeft / totalTime) * 100;
    progressBar.style.width = progressPercent + '%';
    
    timeLeft--;
    setTimeout(updateCountdown, 1000);
}

// Start countdown
updateCountdown();
</script>

<?php
if (!defined('INCLUDED_FROM_PAGE')) {
    include '../includes/footer.php';
}
?>