"""Sign-in through login.html: where each role lands (FR-02, SCRUM-41, CR-002)."""

from selenium.webdriver.common.by import By

import ecosync_ui as ui


def test_super_admin_lands_on_the_account_panel(browser, base_url, super_admin):
    ui.log_in_as_manager(browser, base_url, super_admin["email"], super_admin["password"])

    assert "/users.html" in browser.current_url  # with #overview, the open tab
    assert browser.find_element(By.ID, "role").get_attribute("textContent").strip() == ui.ROLE_NAMES["SUPER_ADMIN"]
    assert browser.find_element(By.ID, "who").get_attribute("textContent").strip() != ""
    # Account managers never see inside a Space: the dashboard sends them back to the panel.
    browser.get(ui.page_url(base_url, "dashboard.html"))
    ui.wait_for_users(browser)


def test_building_operator_lands_on_the_dashboard(browser, base_url, owner):
    ui.log_in(browser, base_url, owner["email"], owner["password"])

    assert browser.find_element(By.ID, "role").get_attribute("textContent").strip() == ui.ROLE_NAMES["USER"]
    assert browser.find_element(By.ID, "who").get_attribute("textContent").strip() != ""
    assert not browser.find_element(By.ID, "users-link").is_displayed()
    assert browser.find_elements(By.CSS_SELECTOR, "#zones li.device")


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
