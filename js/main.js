// Main JavaScript File for GREENWorld Travel Website

// DOM Ready Function
document.addEventListener('DOMContentLoaded', function() {
    // Initialize all functionality
    initMobileMenu();
    initModalFunctions();
    initDatePickers();
    initSmoothScroll();
});

// Mobile Menu Toggle
function initMobileMenu() {
    const menuToggle = document.querySelector('.menu-toggle');
    const navMenu = document.querySelector('.nav-menu');
    
    if (menuToggle) {
        menuToggle.addEventListener('click', function() {
            navMenu.classList.toggle('active');
            this.querySelector('i').classList.toggle('fa-bars');
            this.querySelector('i').classList.toggle('fa-times');
        });
    }
    
    // Close menu when clicking on a link
    const navLinks = document.querySelectorAll('.nav-menu a');
    navLinks.forEach(link => {
        link.addEventListener('click', function() {
            navMenu.classList.remove('active');
            if (menuToggle) {
                menuToggle.querySelector('i').classList.add('fa-bars');
                menuToggle.querySelector('i').classList.remove('fa-times');
            }
        });
    });
}

// Modal Functions
function initModalFunctions() {
    // Login Modal
    window.openLoginModal = function() {
        document.getElementById('loginModal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
    
    window.closeLoginModal = function() {
        document.getElementById('loginModal').style.display = 'none';
        document.body.style.overflow = 'auto';
    }
    
    // Close modal when clicking outside
    const modals = document.querySelectorAll('.modal');
    modals.forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        });
    });
    
    // Close modal with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            modals.forEach(modal => {
                if (modal.style.display === 'flex') {
                    modal.style.display = 'none';
                    document.body.style.overflow = 'auto';
                }
            });
        }
    });
}

// Date Picker Initialization
function initDatePickers() {
    const today = new Date().toISOString().split('T')[0];
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    const tomorrowStr = tomorrow.toISOString().split('T')[0];
    
    // Only restrict the earliest selectable date. Values are NEVER overwritten here: the search form keeps
    // what the visitor typed (or stays empty = "any date"), and the booking pop-ups set their own dates.
    const dateInputs = document.querySelectorAll('input[type="date"]');
    dateInputs.forEach(input => {
        if (input.id === 'travelDate' || input.name === 'travel_date' ||
            input.id === 'checkinDate' || input.name === 'check_in') {
            input.min = today;
        }
        if (input.id === 'checkoutDate' || input.name === 'check_out') {
            input.min = tomorrowStr;
        }
    });
}

// Smooth Scroll for Anchor Links
function initSmoothScroll() {
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            
            const targetId = this.getAttribute('href');
            if (targetId === '#') return;
            
            const targetElement = document.querySelector(targetId);
            if (targetElement) {
                window.scrollTo({
                    top: targetElement.offsetTop - 80,
                    behavior: 'smooth'
                });
            }
        });
    });
}

// Package Filtering
function filterPackages() {
    const destination = document.getElementById('destination').value;
    const duration = document.getElementById('duration').value;
    const priceRange = document.getElementById('price-range').value;
    
    const packages = document.querySelectorAll('.package-card');
    
    packages.forEach(pkg => {
        let show = true;
        
        // Filter by destination
        if (destination && pkg.id !== destination) {
            show = false;
        }
        
        // Filter by price range
        if (priceRange) {
            const priceRangeParts = priceRange.split('-');
            const minPrice = parseInt(priceRangeParts[0]);
            const maxPrice = priceRangeParts[1] === '+' ? Infinity : parseInt(priceRangeParts[1]);
            
            const priceText = pkg.querySelector('.price').innerText.replace(/[^\d]/g, '');
            const price = parseInt(priceText);
            
            if (price < minPrice || price > maxPrice) {
                show = false;
            }
        }
        
        pkg.style.display = show ? 'block' : 'none';
        
        // Add animation
        if (show) {
            pkg.style.animation = 'fadeIn 0.5s ease';
        }
    });
}

// Hotel Search
function searchHotels() {
    const destination = document.getElementById('hotelDestination').value.toLowerCase();
    const hotels = document.querySelectorAll('.hotel-card');
    let foundResults = false;
    
    hotels.forEach(hotel => {
        const hotelName = hotel.querySelector('h3').innerText.toLowerCase();
        const hotelLocation = hotel.querySelector('.hotel-info p').innerText.toLowerCase();
        
        if (!destination || hotelName.includes(destination) || hotelLocation.includes(destination)) {
            hotel.style.display = 'block';
            hotel.style.animation = 'fadeIn 0.5s ease';
            foundResults = true;
        } else {
            hotel.style.display = 'none';
        }
    });
    
    // Show message if no results
    const container = document.getElementById('hotelsContainer');
    let message = container.querySelector('.no-results');
    
    if (!foundResults) {
        if (!message) {
            message = document.createElement('div');
            message.className = 'no-results';
            message.innerHTML = '<p>No hotels found matching your search. Try different criteria.</p>';
            container.appendChild(message);
        }
    } else if (message) {
        message.remove();
    }
}

// Hotel Rating Filter
function filterByRating(rating) {
    const starBtns = document.querySelectorAll('.star-btn');
    starBtns.forEach(btn => btn.classList.remove('active'));
    event.target.classList.add('active');
    
    const hotels = document.querySelectorAll('.hotel-card');
    hotels.forEach(hotel => {
        const stars = hotel.querySelectorAll('.rating i.fas.fa-star').length;
        if (stars >= rating) {
            hotel.style.display = 'block';
            hotel.style.animation = 'fadeIn 0.5s ease';
        } else {
            hotel.style.display = 'none';
        }
    });
}

// Form Validation
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return true;
    
    const inputs = form.querySelectorAll('input[required], select[required], textarea[required]');
    let isValid = true;
    
    inputs.forEach(input => {
        if (!input.value.trim()) {
            input.style.borderColor = '#dc3545';
            isValid = false;
            
            // Add error message
            let error = input.parentElement.querySelector('.error-message');
            if (!error) {
                error = document.createElement('div');
                error.className = 'error-message';
                error.style.color = '#dc3545';
                error.style.fontSize = '0.875rem';
                error.style.marginTop = '0.25rem';
                error.innerText = 'This field is required';
                input.parentElement.appendChild(error);
            }
        } else {
            input.style.borderColor = '#ddd';
            const error = input.parentElement.querySelector('.error-message');
            if (error) error.remove();
            
            // Email validation
            if (input.type === 'email') {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(input.value)) {
                    input.style.borderColor = '#dc3545';
                    isValid = false;
                    
                    let error = input.parentElement.querySelector('.error-message');
                    if (!error) {
                        error = document.createElement('div');
                        error.className = 'error-message';
                        error.style.color = '#dc3545';
                        error.style.fontSize = '0.875rem';
                        error.style.marginTop = '0.25rem';
                        error.innerText = 'Please enter a valid email address';
                        input.parentElement.appendChild(error);
                    }
                }
            }
            
            // Phone validation
            if (input.type === 'tel') {
                const phoneRegex = /^[+]?[\d\s\-()]+$/;
                if (!phoneRegex.test(input.value)) {
                    input.style.borderColor = '#dc3545';
                    isValid = false;
                    
                    let error = input.parentElement.querySelector('.error-message');
                    if (!error) {
                        error = document.createElement('div');
                        error.className = 'error-message';
                        error.style.color = '#dc3545';
                        error.style.fontSize = '0.875rem';
                        error.style.marginTop = '0.25rem';
                        error.innerText = 'Please enter a valid phone number';
                        input.parentElement.appendChild(error);
                    }
                }
            }
        }
    });
    
    return isValid;
}

// Testimonial Carousel (if needed)
function initTestimonialCarousel() {
    const testimonialGrid = document.querySelector('.testimonial-grid');
    if (!testimonialGrid) return;
    
    const testimonials = testimonialGrid.querySelectorAll('.testimonial-card');
    if (testimonials.length <= 3) return;
    
    // Add navigation arrows for carousel
    const container = testimonialGrid.parentElement;
    container.style.position = 'relative';
    
    const prevBtn = document.createElement('button');
    prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
    prevBtn.className = 'carousel-btn prev';
    prevBtn.style.cssText = `
        position: absolute;
        left: -20px;
        top: 50%;
        transform: translateY(-50%);
        background: var(--primary-color);
        color: white;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        cursor: pointer;
        z-index: 10;
    `;
    
    const nextBtn = document.createElement('button');
    nextBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
    nextBtn.className = 'carousel-btn next';
    nextBtn.style.cssText = `
        position: absolute;
        right: -20px;
        top: 50%;
        transform: translateY(-50%);
        background: var(--primary-color);
        color: white;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        cursor: pointer;
        z-index: 10;
    `;
    
    container.appendChild(prevBtn);
    container.appendChild(nextBtn);
    
    let currentIndex = 0;
    const itemsPerView = window.innerWidth < 768 ? 1 : window.innerWidth < 992 ? 2 : 3;
    
    function updateCarousel() {
        const width = testimonials[0].offsetWidth + 32; // width + gap
        testimonialGrid.style.transform = `translateX(-${currentIndex * width}px)`;
        testimonialGrid.style.transition = 'transform 0.3s ease';
    }
    
    prevBtn.addEventListener('click', () => {
        if (currentIndex > 0) {
            currentIndex--;
            updateCarousel();
        }
    });
    
    nextBtn.addEventListener('click', () => {
        if (currentIndex < testimonials.length - itemsPerView) {
            currentIndex++;
            updateCarousel();
        }
    });
    
    // Handle window resize
    window.addEventListener('resize', function() {
        currentIndex = 0;
        updateCarousel();
    });
}

// Initialize carousel on page load
window.addEventListener('load', initTestimonialCarousel);

// Back to Top Button
function initBackToTop() {
    const backToTopBtn = document.createElement('button');
    backToTopBtn.innerHTML = '<i class="fas fa-chevron-up"></i>';
    backToTopBtn.id = 'backToTop';
    backToTopBtn.style.cssText = `
        position: fixed;
        bottom: 30px;
        right: 30px;
        background: var(--primary-color);
        color: white;
        border: none;
        width: 50px;
        height: 50px;
        border-radius: 50%;
        cursor: pointer;
        display: none;
        z-index: 1000;
        box-shadow: var(--shadow);
        transition: var(--transition);
    `;
    
    document.body.appendChild(backToTopBtn);
    
    backToTopBtn.addEventListener('mouseenter', function() {
        this.style.transform = 'scale(1.1)';
        this.style.backgroundColor = 'var(--secondary-color)';
    });
    
    backToTopBtn.addEventListener('mouseleave', function() {
        this.style.transform = 'scale(1)';
        this.style.backgroundColor = 'var(--primary-color)';
    });
    
    backToTopBtn.addEventListener('click', function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });
    
    window.addEventListener('scroll', function() {
        if (window.pageYOffset > 300) {
            backToTopBtn.style.display = 'block';
        } else {
            backToTopBtn.style.display = 'none';
        }
    });
}

// Initialize back to top button
initBackToTop();

