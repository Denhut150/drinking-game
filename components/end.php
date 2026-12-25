<div id="ageGateModal" class="age-gate-backdrop" role="dialog" aria-modal="true" aria-labelledby="ageGateTitle" hidden>
    <div class="age-gate-card">
        <div class="age-gate-badge">18+</div>
        <h2 id="ageGateTitle">Korhatáros tartalom</h2>
        <p>
            A PartyHub oldalon alkohollal összefüggésbe hozható játékok (például sörponghoz), tartalmak és versenyek szerepelnek.
            A folytatáshoz igazolnod kell, hogy elmúltál 18 éves.
        </p>
        <div class="age-gate-actions">
            <button type="button" id="ageGateAccept" class="btn">Elmúltam 18 éves — Belépek</button>
            <button type="button" id="ageGateDecline" class="btn btn-secondary">Kilépés</button>
        </div>
    </div>
</div>

<style>
.age-gate-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(6, 9, 15, 0.88);
    backdrop-filter: blur(6px);
}
.age-gate-backdrop[hidden] {
    display: none;
}
.age-gate-card {
    width: 100%;
    max-width: 440px;
    padding: 28px 24px;
    border-radius: 14px;
    border: 1px solid rgba(0, 255, 204, 0.25);
    background: #111622;
    color: #f3f6fb;
    text-align: center;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.65);
}
.age-gate-badge {
    display: inline-block;
    margin-bottom: 12px;
    padding: 4px 12px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 0.9rem;
    color: #091114;
    background: #00ffcc;
}
.age-gate-card h2 {
    margin: 0 0 10px;
    font-size: 1.4rem;
}
.age-gate-card p {
    margin: 0 0 22px;
    line-height: 1.55;
    color: #b8c2d4;
    font-size: 0.96rem;
}
.age-gate-actions {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
body.age-gate-locked {
    overflow: hidden;
}
</style>

<script>
(() => {
    const STORAGE_KEY = 'partyhub_age_verified_v1';
    const modal = document.getElementById('ageGateModal');
    const acceptBtn = document.getElementById('ageGateAccept');
    const declineBtn = document.getElementById('ageGateDecline');

    if (!modal || !acceptBtn || !declineBtn) return;

    let isVerified = false;
    try {
        isVerified = localStorage.getItem(STORAGE_KEY) === '1';
    } catch (e) {
        isVerified = false;
    }

    const openModal = () => {
        modal.hidden = false;
        document.body.classList.add('age-gate-locked');
    };

    const closeModal = () => {
        modal.hidden = true;
        document.body.classList.remove('age-gate-locked');
    };

    if (!isVerified) {
        openModal();
    }

    acceptBtn.addEventListener('click', () => {
        try {
            localStorage.setItem(STORAGE_KEY, '1');
        } catch (e) {}
        closeModal();
    });

    declineBtn.addEventListener('click', () => {
        window.location.href = 'https://www.google.com';
    });
})();
</script>

</div>
</main>
<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-brand">
            <strong>PartyHub — Drinking Games</strong>
            <span class="footer-tagline">„Játssz okosan, igyál mértékkel!” 18+</span>
        </div>
        <div class="footer-meta">
            <span class="footer-muted">© <?= date('Y') ?> PartyHub</span>
        </div>
    </div>
</footer>
</body>
</html>