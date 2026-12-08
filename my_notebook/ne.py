from selenium import webdriver
from selenium.webdriver.chrome.service import Service
from webdriver_manager.chrome import ChromeDriverManager
from bs4 import BeautifulSoup
from datetime import datetime
import time
import urllib.parse

def get_page_text_with_selenium(url):
    options = webdriver.ChromeOptions()
    options.add_argument('--headless')
    options.add_argument('--disable-gpu')
    options.add_argument('--no-sandbox')
    options.add_argument('--disable-dev-shm-usage')
    options.add_argument('user-agent=Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36')
    
    try:
        driver = webdriver.Chrome(service=Service(ChromeDriverManager().install()), options=options)
        driver.get(url)
        time.sleep(7)
        html = driver.page_source
        soup = BeautifulSoup(html, 'html.parser')
        text = soup.get_text()
        driver.quit()
        return soup, text
    except:
        return None, ""

def extract_job_titles(soup, search_terms):
    titles = []
    if not soup:
        return titles
    links = soup.find_all('a')
    for link in links:
        text = link.get_text()
        if any(term in text for term in search_terms):
            title = text.strip().replace('\n', ' ')
            if len(title) > 5 and not any(x in title for x in ["Daxil ol", "Qeydiyyat", "Haqqımızda", "Əlaqə", "Bütün Vakansiyalar"]):
                titles.append(title[:80])
    return list(set(titles))

def main():
    now = datetime.now()
    date_dot = now.strftime('%d.%m.%Y')
    date_dash = now.strftime('%d-%m-%Y')
    
    months_az = {"01": "Yanvar", "02": "Fevral", "03": "Mart", "04": "Aprel", "05": "May", "06": "İyun", "07": "İyul", "08": "Avqust", "09": "Sentyabr", "10": "Oktabr", "11": "Noyabr", "12": "Dekabr"}
    date_text = f"{now.strftime('%d')} {months_az[now.strftime('%m')]}"
    
    search_terms = [date_dot, date_dash, date_text, "Bugün", "Bugun", "Today"]
    
    sites = [
        {"name": "SmartJob.az", "url": "https://smartjob.az/vacancies"},
        {"name": "Busy.az", "url": "https://busy.az"},
        {"name": "Glorri.az", "url": "https://glorri.az/vacancies"},
        {"name": "Work.az", "url": "https://work.az/vacancies"},
        {"name": "Azvak.az", "url": "https://azvak.az"}
    ]
    
    total_today = 0
    all_discovered_titles = []
    
    for site in sites:
        soup, page_text = get_page_text_with_selenium(site["url"])
        site_count = 0
        
        for term in search_terms:
            site_count += page_text.count(term)
            
        if site_count > 30:
            site_count = int(site_count / 3)
            
        total_today += site_count
        
        extracted_titles = extract_job_titles(soup, search_terms)
        for t in extracted_titles:
            all_discovered_titles.append(f"[{site['name']}] {t}")
            
    print(f"Total jobs posted today: {total_today}")
    print("\nJob Titles:")
    for index, title in enumerate(all_discovered_titles[:50], 1):
        print(f"{index}. {title}")

if __name__ == "__main__":
    main()