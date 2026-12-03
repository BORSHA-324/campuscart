// Contact options: seller phone number (Call Seller) and private in-app messaging.
import { test, expect } from '@playwright/test';
import { createListing, createUser, fixture, login, logout } from './helpers.js';

test.describe('Contacting the seller', () => {
  test('seller adds a phone number; logged-in buyers get a Call Seller link', async ({ page }) => {
    const seller = createUser('phoneseller');
    const buyer = createUser('phonebuyer');
    const title = `Phone test calculator ${Date.now()}`;

    await login(page, seller);
    // Invalid numbers are rejected with a message next to the field.
    await page.goto('sell.php');
    await page.getByTestId('contact-phone').fill('call me maybe');
    await page.getByTestId('listing-submit').click();
    await expect(page.locator('#contact_phone-error')).toContainText('digits');

    const id = await createListing(page, { title, phone: '+880 1712-345678' });
    // The seller sees no contact buttons on their own listing.
    await expect(page.getByTestId('contact-options')).toHaveCount(0);
    await expect(page.getByTestId('message-seller')).toHaveCount(0);
    // The Sell form remembers the number for the next listing.
    await page.goto('sell.php');
    await expect(page.getByTestId('contact-phone')).toHaveValue('+8801712345678');
    await logout(page);

    // Guests do not see the number.
    await page.goto(`listing.php?id=${id}`);
    await expect(page.getByTestId('call-seller')).toHaveCount(0);
    await expect(page.locator('main')).not.toContainText('8801712345678');

    await login(page, buyer);
    await page.goto(`listing.php?id=${id}`);
    const options = page.getByTestId('contact-options');
    await expect(options.getByTestId('message-seller')).toBeVisible();
    await expect(options.getByTestId('contact-seller')).toHaveAttribute('href', /^mailto:/);
    await expect(options.getByTestId('call-seller')).toHaveAttribute('href', 'tel:+8801712345678');
    await expect(page.getByTestId('seller-phone')).toHaveText('+8801712345678');
  });

  test('buyer and seller chat privately, live, linked to the listing', async ({
    page,
    browser,
    baseURL,
  }) => {
    const seller = createUser('chatseller');
    const buyer = createUser('chatbuyer');
    const outsider = createUser('chatoutsider');
    const tag = `chat${Date.now()}`;
    const [listingId] = fixture('listings', seller.email, 1, tag);

    // Buyer opens the listing and starts a chat.
    await login(page, buyer);
    await page.goto(`listing.php?id=${listingId}`);
    await expect(page.getByTestId('call-seller')).toHaveCount(0); // no phone on this listing
    await page.getByTestId('message-seller').click();
    await expect(page).toHaveURL(/messages\.php\?c=\d+/);
    const conversationId = Number(new URL(page.url()).searchParams.get('c'));
    await expect(page.getByTestId('chat-partner')).toHaveText(seller.name);
    await expect(page.getByTestId('chat-listing')).toContainText(`${tag} notes item 1`);

    // An empty chat shows "No messages yet" once, even after several live updates.
    const emptyNote = page.locator('.chat-empty');
    await expect(emptyNote).toHaveCount(1);
    for (let poll = 0; poll < 2; poll++) {
      await page.waitForResponse(
        (r) => r.url().includes('api/messages.php') && r.request().method() === 'GET',
      );
    }
    await expect(emptyNote).toHaveCount(1);

    // HTML in a message is shown as text, never run.
    await page
      .getByTestId('chat-input')
      .fill('Hi! Is it available? <b>bold</b><img src=x onerror=alert(1)>');
    await page.getByTestId('chat-send').click();
    const buyerMessages = page.getByTestId('chat-message');
    await expect(buyerMessages).toHaveCount(1);
    await expect(buyerMessages.first().locator('.chat-bubble')).toHaveText(
      'Hi! Is it available? <b>bold</b><img src=x onerror=alert(1)>',
    );
    await expect(page.locator('.chat-bubble b, .chat-bubble img')).toHaveCount(0);
    await expect(buyerMessages.first().locator('.chat-sender')).toHaveText('You');
    await expect(page.getByTestId('chat-input')).toHaveValue('');
    await expect(emptyNote).toHaveCount(0); // the note disappears with the first message

    // Seller (second browser) sees the unread badge and the conversation.
    const sellerContext = await browser.newContext({ baseURL });
    const sellerPage = await sellerContext.newPage();
    await login(sellerPage, seller);
    await expect(sellerPage.getByTestId('nav-messages').locator('[data-unread-badge]')).toHaveText(
      '1',
    );
    await sellerPage.getByTestId('nav-messages').click();
    const item = sellerPage.getByTestId('conversation-item');
    await expect(item).toHaveCount(1);
    await expect(item).toContainText(buyer.name);
    await expect(item).toContainText(`${tag} notes item 1`);
    await item.click();
    const sellerMessages = sellerPage.getByTestId('chat-message');
    await expect(sellerMessages).toHaveCount(1);
    await expect(sellerMessages.first().locator('.chat-sender')).toHaveText(buyer.name);
    await expect(sellerMessages.first().locator('time')).toHaveText(/^\d{2}:\d{2}$/);
    await expect(
      sellerPage.getByTestId('nav-messages').locator('[data-unread-badge]'),
    ).toBeHidden();

    // Reply with Enter; the buyer's open chat receives it without a reload.
    await sellerPage.getByTestId('chat-input').fill('Yes, meet at the library at 3?');
    await sellerPage.getByTestId('chat-input').press('Enter');
    await expect(sellerMessages).toHaveCount(2);
    await expect(buyerMessages).toHaveCount(2, { timeout: 15_000 });
    await expect(buyerMessages.nth(1).locator('.chat-bubble')).toHaveText(
      'Yes, meet at the library at 3?',
    );
    await expect(buyerMessages.nth(1).locator('.chat-sender')).toHaveText(seller.name);

    // Shift+Enter adds a new line instead of sending.
    await sellerPage.getByTestId('chat-input').fill('Line one');
    await sellerPage.getByTestId('chat-input').press('Shift+Enter');
    await sellerPage.getByTestId('chat-input').pressSequentially('Line two');
    await expect(sellerMessages).toHaveCount(2);
    await sellerPage.getByTestId('chat-send').click();
    await expect(sellerMessages.nth(2).locator('.chat-bubble')).toHaveText('Line one\nLine two');

    // Previous conversations stay available, and Message Seller reopens the same chat.
    await page.goto('messages.php');
    await expect(page.getByTestId('conversation-item')).toContainText(`${tag} notes item 1`);
    await page.goto(`listing.php?id=${listingId}`);
    await expect(page.getByTestId('message-seller')).toHaveAttribute(
      'href',
      new RegExp(`messages\\.php\\?c=${conversationId}$`),
    );
    await sellerContext.close();

    // Another student cannot open, read or write in this conversation.
    await logout(page);
    await login(page, outsider);
    const response = await page.goto(`messages.php?c=${conversationId}`);
    expect(response.status()).toBe(404);
    const read = await page.request.get(`api/messages.php?conversation_id=${conversationId}`);
    expect(read.status()).toBe(404);
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const write = await page.request.post('api/messages.php', {
      headers: { 'X-CSRF-Token': token },
      data: { conversation_id: conversationId, body: 'Let me in' },
    });
    expect(write.status()).toBe(404);
    await page.goto('messages.php');
    await expect(page.getByTestId('no-conversations')).toBeVisible();
  });

  test('a seller cannot message themselves and APIs need login and a CSRF token', async ({
    page,
  }) => {
    const seller = createUser('selfseller');
    const [listingId] = fixture('listings', seller.email, 1, `self${Date.now()}`);

    // Logged out: API refuses, and the messages page asks to log in.
    const anonymous = await page.request.get('api/conversations.php');
    expect(anonymous.status()).toBe(401);
    await page.goto('messages.php');
    await expect(page).toHaveURL(/login\.php/);

    await login(page, seller);
    await page.goto(`listing.php?id=${listingId}`);
    await expect(page.getByTestId('message-seller')).toHaveCount(0);

    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const self = await page.request.post('api/conversation-start.php', {
      headers: { 'X-CSRF-Token': token },
      data: { listing_id: listingId },
    });
    expect(self.status()).toBe(422);
    expect((await self.json()).error).toContain('cannot message yourself');

    const noToken = await page.request.post('api/conversation-start.php', {
      data: { listing_id: listingId },
    });
    expect(noToken.status()).toBe(403);
  });
});
