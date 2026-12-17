"""Login through login.html (FR-02, SCRUM-41)."""

from selenium.webdriver.common.by import By

import ecosync_ui as ui


def test_super_admin_logs_in_and_sees_role(browser, base_url, super_admin):
    ui.log_in(browser, base_url, super_admin["email"], super_admin["password"])

    assert browser.current_url.endswith("dashboard.html")
    assert browser.find_element(By.ID, "role").text.strip() == ui.ROLE_NAMES["SUPER_ADMIN"]
    assert browser.find_element(By.ID, "who").text.strip() != ""
    # Only the Super Admin gets the link to the users page.
    assert browser.find_element(By.ID, "users-link").is_displayed()


def test_wrong_password_is_refused(browser, base_url, super_admin):
    # One failed try per run. The app blocks an email after 5 failed logins in 15 minutes,
    # and the next successful login of the same email clears the count.
    ui.open_login(browser, base_url)
    ui.submit_login(browser, super_admin["email"], super_admin["password"] + "-wrong")

    assert ui.visible_message(browser) == ui.LOGIN_REFUSAL
    assert "error" in browser.find_element(By.ID, "message").get_attribute("class").split()
    assert browser.current_url.endswith("login.html")
    assert browser.find_element(By.ID, "login-form").is_displayed()
    assert not browser.find_element(By.ID, "account").is_displayed()
    # The button is enabled again so the person can retry.
    assert browser.find_element(By.CSS_SELECTOR, "#login-form button[type=submit]").is_enabled()
