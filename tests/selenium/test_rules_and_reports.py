"""Rules and Reports for the building operator and for an ordinary User (CR-002, SCRUM-132)."""

import uuid

from selenium.webdriver.common.by import By
from selenium.webdriver.support import expected_conditions as EC
from selenium.webdriver.support.ui import Select

import ecosync_ui as ui


def test_owner_creates_the_rule_from_the_user_trial(browser, base_url, owner):
    """SCRUM-132: "turn lights off in empty rooms after 15 minutes". Saved switched off, so it changes nothing."""
    name = f"Selenium rule {uuid.uuid4().hex[:8]}"
    ui.log_in(browser, base_url, owner["email"], owner["password"])
    browser.get(ui.page_url(base_url, "rules.html"))
    ui.wait(browser).until(EC.element_to_be_clickable((By.ID, "rule-add"))).click()
    Select(browser.find_element(By.ID, "rule-condition")).select_by_value("ZONE_EMPTY")
    Select(browser.find_element(By.ID, "rule-action")).select_by_value("LIGHTS_OFF")
    grace = browser.find_element(By.ID, "rule-grace")
    grace.clear()
    grace.send_keys("15")
    browser.find_element(By.ID, "rule-name").send_keys(name)
    enabled = browser.find_element(By.ID, "rule-enabled")
    browser.execute_script("arguments[0].scrollIntoView({block: 'center'});", enabled)
    enabled.click()
    browser.find_element(By.ID, "rule-save").click()

    assert ui.visible_message(browser) == f"{name} was saved."
    ui.wait(browser).until(lambda d: name in d.find_element(By.ID, "rule-rows").text)


def test_reports_shows_an_ordinary_user_the_summaries_and_no_error(browser, base_url, user_account):
    ui.log_in(browser, base_url, user_account["email"], user_account["password"])
    browser.get(ui.page_url(base_url, "reports.html"))
    ui.wait(browser).until(lambda d: d.find_element(By.ID, "updated").text.strip() != "")

    assert browser.find_element(By.ID, "weekly-link").is_displayed()
    assert browser.find_element(By.ID, "own-reports").is_displayed()
    for hidden in ("message", "run-row", "empty", "content"):
        assert not browser.find_element(By.ID, hidden).is_displayed(), hidden
