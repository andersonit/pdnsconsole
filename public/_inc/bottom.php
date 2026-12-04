  </main>
  
  <footer class="border-top py-5 footer bg-white">
    <div class="container">
      <div class="row g-4">
        <div class="col-lg-4">
          <div class="d-flex align-items-center mb-3">
            <i class="bi bi-shield-check me-2 text-primary fs-4"></i>
            <span class="fw-bold fs-5">PDNS Console</span>
          </div>
          <p class="text-secondary">Professional PowerDNS web management interface with enterprise-grade features, security, and multi-tenant architecture.</p>
          <div class="d-flex gap-3">
            <a href="https://github.com/andersonit/pdnsconsole" class="text-decoration-none" target="_blank" rel="noopener">
              <i class="bi bi-github fs-5"></i>
            </a>
          </div>
        </div>
        <div class="col-lg-2 col-md-6">
          <h6 class="fw-bold mb-3">Product</h6>
          <ul class="list-unstyled">
            <li class="mb-2"><a href="/#features" class="text-decoration-none text-secondary">Features</a></li>
            <li class="mb-2"><a href="/#pricing" class="text-decoration-none text-secondary">Pricing</a></li>
            <li class="mb-2"><a href="https://github.com/andersonit/pdnsconsole" class="text-decoration-none text-secondary">Download</a></li>
            <li class="mb-2"><a href="/#faq" class="text-decoration-none text-secondary">FAQ</a></li>
          </ul>
        </div>
        <div class="col-lg-2 col-md-6">
          <h6 class="fw-bold mb-3">Support</h6>
          <ul class="list-unstyled">
            <li class="mb-2"><a href="/contact.php" class="text-decoration-none text-secondary">Contact</a></li>
            <li class="mb-2"><a href="https://github.com/andersonit/pdnsconsole/issues" class="text-decoration-none text-secondary" target="_blank">GitHub Issues</a></li>
            <li class="mb-2"><a href="https://github.com/andersonit/pdnsconsole/blob/main/README.md" class="text-decoration-none text-secondary" target="_blank">Documentation</a></li>
          </ul>
        </div>
        <div class="col-lg-2 col-md-6">
          <h6 class="fw-bold mb-3">Legal</h6>
          <ul class="list-unstyled">
            <li class="mb-2"><a href="https://github.com/andersonit/pdnsconsole/blob/main/LICENSE.md" class="text-decoration-none text-secondary" target="_blank">License</a></li>
            <li class="mb-2"><a href="/privacy.php" class="text-decoration-none text-secondary">Privacy Policy</a></li>
            <li class="mb-2"><a href="/terms.php" class="text-decoration-none text-secondary">Terms of Service</a></li>
          </ul>
        </div>
        <div class="col-lg-2 col-md-6">
          <h6 class="fw-bold mb-3">Connect</h6>
          <ul class="list-unstyled">
            <li class="mb-2"><a href="/client/login.php" class="text-decoration-none text-secondary">Client Login</a></li>
            <li class="mb-2"><a href="/contact.php" class="text-decoration-none text-secondary">Get in Touch</a></li>
            <li class="mb-2"><a href="https://neowyze.com" class="text-decoration-none text-secondary" target="_blank" rel="noopener">Neowyze Technologies</a></li>
            <li class="mb-2"><a href="#" data-bs-toggle="modal" data-bs-target="#subscribeModal" class="text-decoration-none text-secondary">Mailing List</a></li>
          </ul>
        </div>
      </div>
      <hr class="my-4">
      <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center">
        <div class="text-secondary">
          &copy; <span id="year"></span> PDNS Console. Business Source License (BSL). Free up to 5 zones.
        </div>
        <div class="text-secondary small">
          Made with <i class="bi bi-heart-fill text-danger"></i> for the PowerDNS community
        </div>
      </div>
    </div>
  </footer>


  <!-- Subscribe modal (triggered only by the Subscribe / Mailing List links — never auto-opens) -->
  <div class="modal fade" id="subscribeModal" tabindex="-1" aria-labelledby="subscribeModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="subscribeModalLabel">PDNS Console release announcements</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="text-secondary">A few emails a year — new releases and important updates, only when there is something worth telling you about.</p>
          <form id="pdns-subscribe-form">
            <div class="mb-3">
              <label for="pdns-sub-email" class="form-label">Email address</label>
              <input type="email" class="form-control" id="pdns-sub-email" required placeholder="you@example.com">
            </div>
            <div class="mb-3">
              <label for="pdns-sub-name" class="form-label">Name (optional)</label>
              <input type="text" class="form-control" id="pdns-sub-name" placeholder="Name (optional)">
            </div>
            <button type="submit" class="btn btn-primary w-100">Subscribe</button>
            <p id="pdns-sub-msg" class="small text-secondary mb-0 mt-3">We will send a confirmation email first — the subscription only starts when you click it.</p>
          </form>
        </div>
      </div>
    </div>
  </div>
  <script>
  document.getElementById('pdns-subscribe-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = document.getElementById('pdns-sub-msg');
    msg.textContent = 'Subscribing...';
    msg.className = 'small text-secondary mb-0 mt-3';
    fetch('https://lists.neowyze.com/api/public/subscription', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({
        email: document.getElementById('pdns-sub-email').value.trim(),
        name: document.getElementById('pdns-sub-name').value.trim(),
        list_uuids: ['82eac7b6-9c84-48d6-8600-7a531ad788d5']
      })
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (d && d.data) {
        msg.textContent = 'Almost done — check your inbox and click the confirmation link to finish subscribing.';
        msg.className = 'small text-success mb-0 mt-3';
        e.target.reset();
      } else {
        msg.textContent = (d && d.message) ? d.message : 'Something went wrong — please try again.';
        msg.className = 'small text-danger mb-0 mt-3';
      }
    }).catch(function () {
      msg.textContent = 'Something went wrong — please try again.';
      msg.className = 'small text-danger mb-0 mt-3';
    });
  });
  </script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.getElementById('year').textContent = new Date().getFullYear();
    
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
      anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
          target.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
        }
      });
    });
  </script>
</body>
</html>
