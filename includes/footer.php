    </main>
    
    <footer class="main-footer">
        <div class="footer-container">
            <div class="footer-section">
                <h3>VILLANUEVA RESORT</h3>
                <p>Experience luxury and tranquility at its finest. Your perfect getaway destination awaits.</p>
                <div class="social-links">
                    <a href="https://www.facebook.com/profile.php?id=100064940700540"><i class="fab fa-facebook"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-tripadvisor"></i></a>
                </div>
            </div>
            
            <div class="footer-section">
                <h3>Quick Links</h3>
                <ul>
                    <li><a href="<?php echo $base_path; ?>/index.php">Home</a></li>
                    <li><a href="<?php echo $base_path; ?>/calendar.php">Calendar</a></li>
                    <li><a href="<?php echo $base_path; ?>/index.php#amenities">Amenities</a></li>
                    <li><a href="<?php echo $base_path; ?>/index.php#gallery">Gallery</a></li>
                    <li><a href="<?php echo $base_path; ?>/index.php#contact">Contact Us</a></li>
                </ul>
            </div>
            
            <div class="footer-section">
                <h3>Contact Info</h3>
                <ul class="contact-info">
                    <li><i class="fas fa-map-marker-alt"></i>Montalban San Jose Rizal, Philippines</li>
                    <li><i class="fas fa-phone"></i> 123456789</li>
                    <li><i class="fas fa-envelope"></i> reservations@villanueva.com</li>
                    <li><i class="fas fa-clock"></i> 24/7 Customer Support</li>
                </ul>
            </div>
        </div>
        
        <div class="copyright">
            <p>&copy; <?php echo date('Y'); ?> Villanueva Resort. All rights reserved.</p>
        </div>
    </footer>

    <!-- Simple JavaScript -->
    <script>
    (function() {
        'use strict';
        
        document.addEventListener('DOMContentLoaded', function() {
            // Mobile menu toggle
            const mobileBtn = document.querySelector('.mobile-menu-btn');
            const navMenu = document.querySelector('.main-nav ul');
            
            if (mobileBtn && navMenu) {
                mobileBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    navMenu.classList.toggle('show');
                });
            }
            
            // Smooth scrolling for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function(e) {
                    const targetId = this.getAttribute('href');
                    if (targetId === '#') return;
                    
                    const targetElement = document.querySelector(targetId);
                    if (targetElement) {
                        e.preventDefault();
                        targetElement.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });
            
            console.log('Footer loaded successfully');
        });
    })();
    </script>
</body>
</html>