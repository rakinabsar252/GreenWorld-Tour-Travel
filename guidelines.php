<?php
require_once __DIR__ . '/php/helpers.php';
$pageTitle = 'Travel Guidelines';
$activeNav = 'guide';
include __DIR__ . '/partials/site_header.php';
?>

<section class="page-header">
        <div class="container">
            <h1>Travel Guidelines</h1>
            <p>Essential information for safe travel</p>
        </div>
    </section>

    <section class="guidelines-content">
        <div class="container">
            <div class="guidelines-nav">
                <button class="nav-link active" onclick="showSection('preparation')">Pre-Travel</button>
                <button class="nav-link" onclick="showSection('safety')">Safety Tips</button>
                <button class="nav-link" onclick="showSection('packing')">Packing Guide</button>
                <button class="nav-link" onclick="showSection('health')">Health</button>
                <button class="nav-link" onclick="showSection('culture')">Local Culture</button>
            </div>

            <div class="guideline-section active" id="preparation">
                <h2><i class="fas fa-clipboard-check"></i> Pre-Travel Preparation</h2>
                <div class="guideline-box">
                    <h3><i class="fas fa-file-alt"></i> Documents Checklist</h3>
                    <ul>
                        <li><i class="fas fa-check"></i> Valid Passport (minimum 6 months validity)</li>
                        <li><i class="fas fa-check"></i> Visa (if required)</li>
                        <li><i class="fas fa-check"></i> Travel insurance documents</li>
                        <li><i class="fas fa-check"></i> Flight tickets (print and digital copies)</li>
                        <li><i class="fas fa-check"></i> Hotel reservations confirmation</li>
                        <li><i class="fas fa-check"></i> Driver's license (if renting a vehicle)</li>
                        <li><i class="fas fa-check"></i> Emergency contact numbers</li>
                    </ul>
                </div>
                <div class="guideline-box">
                    <h3><i class="fas fa-tasks"></i> Before You Go</h3>
                    <ul>
                        <li><i class="fas fa-check"></i> Check travel advisories from your government</li>
                        <li><i class="fas fa-check"></i> Register with your embassy/consulate</li>
                        <li><i class="fas fa-check"></i> Inform your bank about travel plans</li>
                        <li><i class="fas fa-check"></i> Download offline maps and translation apps</li>
                        <li><i class="fas fa-check"></i> Check weather forecast for your destination</li>
                        <li><i class="fas fa-check"></i> Make copies of important documents</li>
                        <li><i class="fas fa-check"></i> Learn basic local phrases</li>
                    </ul>
                </div>
            </div>

            <div class="guideline-section" id="safety">
                <h2><i class="fas fa-shield-alt"></i> Safety Tips</h2>
                <div class="guideline-box">
                    <h3><i class="fas fa-user-shield"></i> General Safety</h3>
                    <ul>
                        <li><i class="fas fa-lock"></i> Keep valuables in hotel safe</li>
                        <li><i class="fas fa-eye"></i> Be aware of your surroundings</li>
                        <li><i class="fas fa-taxi"></i> Use licensed transportation only</li>
                        <li><i class="fas fa-moon"></i> Avoid isolated areas at night</li>
                        <li><i class="fas fa-money-bill"></i> Keep emergency cash separate</li>
                        <li><i class="fas fa-passport"></i> Don't carry all documents together</li>
                        <li><i class="fas fa-map"></i> Share your itinerary with family</li>
                    </ul>
                </div>
                <div class="guideline-box">
                    <h3><i class="fas fa-phone-alt"></i> Emergency Contacts in Bangladesh</h3>
                    <div class="emergency-contacts">
                        <div class="contact-item">
                            <i class="fas fa-shield-alt"></i>
                            <div>
                                <strong>Police</strong>
                                <p>999 or 100</p>
                            </div>
                        </div>
                        <div class="contact-item">
                            <i class="fas fa-ambulance"></i>
                            <div>
                                <strong>Ambulance</strong>
                                <p>199 or 102</p>
                            </div>
                        </div>
                        <div class="contact-item">
                            <i class="fas fa-fire-extinguisher"></i>
                            <div>
                                <strong>Fire Service</strong>
                                <p>101 or 109</p>
                            </div>
                        </div>
                        <div class="contact-item">
                            <i class="fas fa-flag"></i>
                            <div>
                                <strong>Tourist Police</strong>
                                <p>01769-679797</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="guideline-section" id="packing">
                <h2><i class="fas fa-suitcase"></i> Packing Guide</h2>
                <div class="guideline-box">
                    <h3><i class="fas fa-star"></i> Essentials</h3>
                    <ul>
                        <li><i class="fas fa-tshirt"></i> Weather-appropriate clothing</li>
                        <li><i class="fas fa-shoe-prints"></i> Comfortable walking shoes</li>
                        <li><i class="fas fa-pills"></i> Personal medications</li>
                        <li><i class="fas fa-battery-full"></i> Power bank and chargers</li>
                        <li><i class="fas fa-tint"></i> Reusable water bottle</li>
                        <li><i class="fas fa-sun"></i> Sunscreen and sunglasses</li>
                        <li><i class="fas fa-umbrella"></i> Rain protection</li>
                        <li><i class="fas fa-first-aid"></i> Basic first aid kit</li>
                    </ul>
                </div>
                <div class="guideline-box">
                    <h3><i class="fas fa-map-marked-alt"></i> For Bangladesh Travel</h3>
                    <ul>
                        <li><i class="fas fa-tshirt"></i> Light cotton clothing (summer)</li>
                        <li><i class="fas fa-thermometer"></i> Warm layers for hill stations</li>
                        <li><i class="fas fa-umbrella"></i> Rain jacket (monsoon season: June-September)</li>
                        <li><i class="fas fa-user-tie"></i> Modest clothing for religious sites</li>
                        <li><i class="fas fa-hands-wash"></i> Hand sanitizer and wet wipes</li>
                        <li><i class="fas fa-mosquito"></i> Insect repellent</li>
                        <li><i class="fas fa-water"></i> Water purification tablets</li>
                        <li><i class="fas fa-socks"></i> Extra socks and undergarments</li>
                    </ul>
                </div>
            </div>

            <div class="guideline-section" id="health">
                <h2><i class="fas fa-heartbeat"></i> Health Guidelines</h2>
                <div class="guideline-box">
                    <h3><i class="fas fa-stethoscope"></i> Health Precautions</h3>
                    <ul>
                        <li><i class="fas fa-user-md"></i> Consult doctor 4-6 weeks before travel</li>
                        <li><i class="fas fa-syringe"></i> Update routine vaccinations</li>
                        <li><i class="fas fa-pills"></i> Carry prescription medications in original packaging</li>
                        <li><i class="fas fa-bottle-water"></i> Drink only bottled or purified water</li>
                        <li><i class="fas fa-utensils"></i> Eat freshly cooked, hot food</li>
                        <li><i class="fas fa-apple-alt"></i> Wash/peel fruits before eating</li>
                        <li><i class="fas fa-hands"></i> Wash hands frequently with soap</li>
                        <li><i class="fas fa-sun"></i> Protect against sun exposure</li>
                    </ul>
                </div>
                <div class="guideline-box">
                    <h3><i class="fas fa-clinic-medical"></i> Recommended for Bangladesh</h3>
                    <ul>
                        <li><i class="fas fa-syringe"></i> Hepatitis A & B vaccines</li>
                        <li><i class="fas fa-syringe"></i> Typhoid vaccine</li>
                        <li><i class="fas fa-syringe"></i> Tetanus booster</li>
                        <li><i class="fas fa-syringe"></i> Malaria prophylaxis (if visiting rural areas)</li>
                        <li><i class="fas fa-syringe"></i> Japanese encephalitis (if visiting during monsoon)</li>
                        <li><i class="fas fa-capsules"></i> Anti-diarrheal medication</li>
                        <li><i class="fas fa-prescription-bottle-alt"></i> Oral rehydration salts</li>
                    </ul>
                </div>
            </div>

            <div class="guideline-section" id="culture">
                <h2><i class="fas fa-hands-helping"></i> Local Culture & Etiquette</h2>
                <div class="guideline-box">
                    <h3><i class="fas fa-mosque"></i> Bangladeshi Customs</h3>
                    <ul>
                        <li><i class="fas fa-handshake"></i> Greet with "Assalamu Alaikum" (peace be upon you)</li>
                        <li><i class="fas fa-hand-point-right"></i> Use right hand for eating and giving/receiving items</li>
                        <li><i class="fas fa-shoe-prints"></i> Remove shoes before entering homes and mosques</li>
                        <li><i class="fas fa-tshirt"></i> Dress modestly, especially in rural areas</li>
                        <li><i class="fas fa-camera"></i> Ask permission before photographing people</li>
                        <li><i class="fas fa-hands"></i> Avoid public displays of affection</li>
                        <li><i class="fas fa-user-friends"></i> Respect elders and use formal titles</li>
                        <li><i class="fas fa-clock"></i> Be flexible with time - "Bangladesh time" is relaxed</li>
                    </ul>
                </div>
                <div class="guideline-box">
                    <h3><i class="fas fa-utensils"></i> Dining Etiquette</h3>
                    <ul>
                        <li><i class="fas fa-hand-point-right"></i> Eat with right hand only</li>
                        <li><i class="fas fa-leaf"></i> Try traditional dishes like biryani, hilsa fish</li>
                        <li><i class="fas fa-coffee"></i> Accept tea when offered (sign of hospitality)</li>
                        <li><i class="fas fa-handshake"></i> Wash hands before and after meals</li>
                        <li><i class="fas fa-comments"></i> Compliment the food - it's appreciated</li>
                        <li><i class="fas fa-gift"></i> Bring small gifts if invited to a home</li>
                        <li><i class="fas fa-clock"></i> Don't rush meals - dining is social time</li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

<?php
$extraJs = ['js/guidelines.js'];
include __DIR__ . '/partials/site_footer.php';
