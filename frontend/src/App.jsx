
import "./App.css";

const BASE = "http://localhost/SourceVia";

const images = {
  hero: "https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1800&q=90",

  ashwagandha:
    "https://commons.wikimedia.org/wiki/Special:FilePath/Ashwagandha%20(Hindi-%20%E0%A4%85%E0%A4%B6%E0%A5%8D%E0%A4%B5%E0%A4%97%E0%A4%82%E0%A4%A7%E0%A4%BE)%20(21599589698).jpg?width=700",

  tulsi:
    "https://commons.wikimedia.org/wiki/Special:FilePath/%28Ocimum%20tenuiflorum%29%20Holy%20Tulasi%20plant%20at%20Kakinada%2001.jpg?width=700",

  guduchi:
  "https://commons.wikimedia.org/wiki/Special:FilePath/Tinospora%20cordifolia%20%283052491270%29.jpg?width=700",
  
  shatavari:
    "https://commons.wikimedia.org/wiki/Special:FilePath/Asparagus%20racemosus.JPG?width=700",
};

const services = [
  { icon: "♧", title: <>Farmer Registration<br />& Crop Listings</> },
  { icon: "♙", title: <>Company Demand<br />Board</> },
  { icon: "▦", title: <>Demand-to-Planting<br />Planner</> },
  { icon: "♢", title: <>Medicinal Crop<br />Passport</> },
  { icon: "♻", title: <>Crop Rescue &<br />Recovery Board</> },
  { icon: "▤", title: <>Purchase Agreements<br />& Order Tracking</> },
  { icon: "▣", title: <>Payment Status<br />Monitoring</> },
];

const workflow = [
  {
    icon: "♧",
    title: "Farmers List Crops",
    description:
      "Farmers register and list their medicinal crops with details and availability.",
  },
  {
    icon: "♙",
    title: "Companies Post Demand",
    description:
      "Ayurvedic companies and manufacturers post their crop requirements.",
  },
  {
    icon: "♧",
    title: "Trade & Agree",
    description:
      "Negotiate, create purchase agreements and track orders securely.",
  },
  {
    icon: "♧",
    title: "Deliver & Grow",
    description:
      "Safe delivery, payment tracking and long-term partnerships.",
  },
];

const crops = [
  {
    name: "Ashwagandha",
    scientific: "Withania somnifera",
    image: images.ashwagandha,
    demand: "High Demand",
    status: "high",
  },
  {
    name: "Tulsi",
    scientific: "Ocimum tenuiflorum",
    image: images.tulsi,
    demand: "In Demand",
    status: "normal",
  },
  {
    name: "Guduchi",
    scientific: "Tinospora cordifolia",
    image: images.guduchi,
    demand: "Growing Demand",
    status: "growing",
  },
  {
    name: "Shatavari",
    scientific: "Asparagus racemosus",
    image: images.shatavari,
    demand: "High Demand",
    status: "normal",
  },
];

function Brand() {
  return (
    <a href="#home" className="brand">
      <span className="brand-leaf">❧</span>
      <span className="brand-text">
        <strong>SourceVia</strong>
        <small>Rooted in Nature · Connected by Trust</small>
      </span>
    </a>
  );
}

function App() {
  return (
    <div className="sourcevia" id="home">
      <header className="site-header">
        <Brand />

        <nav className="main-nav">
          <a className="active" href="#home">Home</a>
          <a href="#about">About</a>
          <a href="#farmers">For Farmers</a>
          <a href="#companies">For Companies</a>
          <a href="#how-it-works">How It Works</a>
          <a href="#resources">Resources</a>
        </nav>

        <div className="nav-actions">
          <a href="#crops" className="search-icon" aria-label="Explore crops">⌕</a>
          <a href={`${BASE}/login.html`} className="nav-login">Login</a>
          <a href={`${BASE}/register.html`} className="nav-cta">Get Started</a>
        </div>
      </header>

      <main>
        <section className="hero-section">
          <img className="hero-background" src={images.hero} alt="" />
          <div className="hero-shade" />

          <div className="hero-copy">
            <span className="eyebrow">THE FUTURE OF MEDICINAL PLANT TRADE</span>
            <h1>
              Connecting Farmers
              <br />
              with Ayurvedic Companies
            </h1>
            <p>
              SourceVia is a trusted platform for sourcing, trading and
              managing medicinal crops — directly from farmers to
              Ayurvedic companies and herbal manufacturers.
            </p>

            <div className="hero-actions">
              <a className="button-primary" href={`${BASE}/register.html`}>
                Join Now <span>→</span>
              </a>
              <a className="button-outline" href="#how-it-works">
                Learn More
              </a>
            </div>

            <div className="hero-benefits">
              <div><span>❧</span><p>Fair Trade<br />& Better Income</p></div>
              <div><span>♢</span><p>Verified Buyers<br />& Sellers</p></div>
              <div><span>❧</span><p>Sustainable<br />Agriculture</p></div>
            </div>
          </div>

          <div className="hero-message">
            <span>Pure Herbs.</span>
            <span>Better Health.</span>
            <span>A Greener Tomorrow.</span>
          </div>
        </section>

        <section className="services-strip">
          {services.map((service, index) => (
            <a
              className="service-item"
              href={
                index === 0
                  ? `${BASE}/register.html?role=farmer`
                  : index === 1
                    ? `${BASE}/register.html?role=company`
                    : `${BASE}/login.html`
              }
              key={index}
            >
              <span className="service-icon">{service.icon}</span>
              <span className="service-title">{service.title}</span>
            </a>
          ))}
        </section>

        <section className="workflow-section" id="how-it-works">
          <div className="workflow-intro">
            <span className="eyebrow">SIMPLE STEPS, BIG IMPACT</span>
            <h2>How SourceVia Works</h2>
            <p>
              From farm to factory — we make the process
              transparent, traceable and efficient.
            </p>
            <a className="button-primary explore-button" href={`${BASE}/login.html`}>
              Explore Full Process <span>→</span>
            </a>
          </div>

          <div className="workflow-cards">
            {workflow.map((step, index) => (
              <div className="workflow-wrap" key={step.title}>
                <article className="workflow-card">
                  <span className="step-number">{index + 1}</span>
                  <span className="workflow-icon">{step.icon}</span>
                  <h3>{step.title}</h3>
                  <p>{step.description}</p>
                </article>
                {index < workflow.length - 1 && (
                  <span className="workflow-arrow">→</span>
                )}
              </div>
            ))}
          </div>
        </section>

        <section className="crops-section" id="crops">
          <div className="crops-intro">
            <span className="eyebrow">FEATURED MEDICINAL CROPS</span>
            <h2>Popular Crops</h2>
            <p>High demand · Great value · Sustainable future</p>
            <a className="button-primary crops-button" href={`${BASE}/login.html`}>
              View All Crops <span>→</span>
            </a>
          </div>

          <div className="crop-grid">
            {crops.map((crop) => (
              <a
                className="crop-card"
                href={`${BASE}/login.html`}
                key={crop.name}
              >
                <img src={crop.image} alt={crop.name} loading="lazy" />
                <div className="crop-details">
                  <h3>{crop.name}</h3>
                  <p>{crop.scientific}</p>
                  <span className={`crop-status ${crop.status}`}>
                    {crop.demand}
                  </span>
                </div>
              </a>
            ))}
          </div>
        </section>

        <section className="impact-strip" id="about">
          <div className="impact-heading">
            Building a Stronger
            <br />
            Medicinal Plant Ecosystem
          </div>
          <div className="impact-stat">
            <span>♧</span>
            <div><strong>1,250+</strong><small>Registered Farmers</small></div>
          </div>
          <div className="impact-stat">
            <span>♙</span>
            <div><strong>420+</strong><small>Partner Companies</small></div>
          </div>
          <div className="impact-stat">
            <span>❧</span>
            <div><strong>15+</strong><small>Medicinal Crop Varieties</small></div>
          </div>
          <div className="impact-stat">
            <span>♢</span>
            <div><strong>98%</strong><small>Successful Trades</small></div>
          </div>
        </section>

        <section className="audience-links" id="farmers">
          <div>
            <span className="eyebrow">GROW WITH SOURCEVIA</span>
            <h2>For Farmers</h2>
            <p>List your medicinal crops and discover company requirements.</p>
            <a className="button-primary" href={`${BASE}/register.html?role=farmer`}>
              Join as a Farmer →
            </a>
          </div>
          <div id="companies">
            <span className="eyebrow">SOURCE WITH CONFIDENCE</span>
            <h2>For Companies</h2>
            <p>Publish your crop demand and connect with medicinal crop growers.</p>
            <a className="button-primary" href={`${BASE}/register.html?role=company`}>
              Join as a Company →
            </a>
          </div>
        </section>
      </main>

      <footer className="site-footer">
        <div className="footer-main">
          <div className="footer-brand-block">
            <Brand />
            <p>
              Connecting medicinal crop farmers and companies
              through a more trusted supply chain.
            </p>
          </div>

          <div className="footer-column">
            <h3>Quick Links</h3>
            <a href="#home">Home</a>
            <a href="#about">About Us</a>
            <a href="#farmers">For Farmers</a>
            <a href="#companies">For Companies</a>
            <a href="#resources">Resources</a>
          </div>

          <div className="footer-column">
            <h3>Support</h3>
            <a href="#resources">Help Center</a>
            <a href="#resources">FAQs</a>
            <a href="#resources">Terms & Conditions</a>
            <a href="#resources">Privacy Policy</a>
          </div>

          <div className="footer-social">
            <h3>Stay Connected</h3>
            <div className="social-icons">
              <a href="#resources" aria-label="Facebook">f</a>
              <a href="#resources" aria-label="Instagram">◎</a>
              <a href="#resources" aria-label="LinkedIn">in</a>
              <a href="#resources" aria-label="YouTube">▶</a>
            </div>
            <a className="newsletter" href={`${BASE}/register.html`}>
              Join the SourceVia community <span>→</span>
            </a>
          </div>
        </div>

        <div className="footer-bottom">
          <span>© 2026 SourceVia. All rights reserved.</span>
          <span>Empowering Farmers · Enriching Ayurveda · Preserving Nature</span>
        </div>
      </footer>
    </div>
  );
}

export default App;
