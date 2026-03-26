<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

// Get current user
$user = getCurrentUser();

// Get base path for relative URLs
$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_path == '/' || $base_path == '\\') {
    $base_path = '';
}
?>
<?php include 'includes/header.php'; ?>

<!-- Hero Section -->
<section class="hero">
    <div class="hero-content">
        
        <h1>Welcome to Paradise</h1>
        <p>Experience what the nature can offer at Villanueva Resort</p>
        <a href="<?php echo $base_path; ?>/calendar.php" class="btn-primary btn-large">Book Your Stay</a>
    </div>
</section>

<!-- Amenities Section -->  
<section id="amenities" class="amenities">
    <div class="section-header">
        <h2>NULL NO WORDS </h2>
        <p>NULL</p>
    </div>
    
    <div class="amenities-grid">
        <div class="amenity-card">
            <i class="fas fa-swimmer"></i>
            <h3>Pool</h3>
            <p>Overlooking the mountains with stunning sunset views</p>
        </div> 
        <div class="amenity-card">
            <i class="fas fa-glass-cheers"></i>
            <h3>Drink until midnight</h3>
            <p>no restriction everything stays here</p>
        </div>
    </div>
</section>

<!-- Gallery Section -->
<section id="gallery" class="gallery">
    <div class="section-header">
        <h2>Photo Gallery</h2>
        <p>Memories waiting to be made</p>
    </div>
    
    <div class="gallery-grid">
        <div class="gallery-item">
            <img src="<?php echo $base_path; ?>/assets/images/gate.jpg" alt="Resort View" onerror="this.src='https://via.placeholder.com/400x300?text=Beach+Front'">
            <div class="overlay">
                <span> Front</span>
            </div>
        </div>
        
        <div class="gallery-item">
            <img src="<?php echo $base_path; ?>/assets/images/map.jpg" alt="Pool" onerror="this.src='https://via.placeholder.com/400x300?text=Infinity+Pool'">
            <div class="overlay">
                <span>map</span>
            </div>
        </div>
        
        <div class="gallery-item">
            <img src="<?php echo $base_path; ?>/assets/images/garden.jpg" alt="garden" onerror="this.src='https://via.placeholder.com/400x300?text=Luxury+Spa'">
            <div class="overlay">
                <span>Garden</span>
            </div>
        </div>
        
        <div class="gallery-item">
            <img src="<?php echo $base_path; ?>/assets/images/ernesto.jpg" alt="ernesto" onerror="this.src='https://via.placeholder.com/400x300?text=Fine+Dining'">
            <div class="overlay">
                <span>Ernesto Section</span>
            </div>
        </div>
        
        <div class="gallery-item">
            <img src="<?php echo $base_path; ?>/assets/images/idk.jpg" alt="Sunset" onerror="this.src='https://via.placeholder.com/400x300?text=Sunset+Views'">
            <div class="overlay">
                <span>sample image</span>
            </div>
        </div>
        
        <div class="gallery-item">
            <img src="<?php echo $base_path; ?>/assets/images/information.jpg" alt="information" onerror="this.src='https://via.placeholder.com/400x300?text=Luxury+Rooms'">
            <div class="overlay">
                <span>Information</span>
            </div>
        </div>
    </div>
</section>

<!-- Contact Section -->
<section id="contact" class="contact">
    <div class="section-header">
        <h2>Contact Us</h2>
        <p>We're here to help you plan your perfect stay</p>
    </div>
    
    <div class="contact-container">
        <div class="contact-info">
            <div class="info-item">
                <i class="fas fa-map-marker-alt"></i>
                <div>
                    <h3>Location</h3>
                    <p>Montalban San Jose Rizal<br>Philippines</p>
                </div>
            </div>
            
            <div class="info-item">
                <i class="fas fa-phone"></i>
                <div>
                    <h3>Phone</h3>
                    <p>123456789<br>123456789</p>
                </div>
            </div>
            
            <div class="info-item">
                <i class="fas fa-envelope"></i>
                <div>
                    <h3>Email</h3>
                    <p>reservations@villanueva.com<br>info@villanueva.com</p>
                </div>
            </div>
            
            <div class="info-item">
                <i class="fas fa-clock"></i>
                <div>
                    <h3>Office Hours</h3>
                    <p>Monday - Sunday: 24/7<br>Customer Support Available</p>
                </div>
            </div>
        </div>
        
        <form class="contact-form" method="POST" action="<?php echo $base_path; ?>/contact-process.php">
            <div class="form-row">
                <div class="form-group">
                    <input type="text" name="name" placeholder="Your Name" required>
                </div>
                <div class="form-group">
                    <input type="email" name="email" placeholder="Your Email" required>
                </div>
            </div>

            <div class="form-group">
                <input type="text" name="subject" placeholder="Subject" required>
            </div>

            <div class="form-group">
                <textarea name="message" rows="5" placeholder="Your Message" required></textarea>
            </div>

            <button type="submit" class="btn-primary">Send Message</button>
        </form>
    </div>
</section>

<?php include 'includes/footer.php'; ?>