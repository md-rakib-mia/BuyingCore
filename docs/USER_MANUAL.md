# BuyingCore: User Manual (for buyers / customers)

> **Screenshots are placeholders.** No screenshots were taken in the build sandbox, so each `![SCREENSHOT TO ADD: …]` line marks a picture to capture after the first real installation (save into `docs/screenshots/`). The steps below are taken from the actual screens and rules in the code.

## 1. Create an account and verify your email

1. Open the site and choose **Create account**.
   ![SCREENSHOT TO ADD: customer-register-form](screenshots/customer-register-form.png)
2. Fill in: **Name**, **Email**, **Username** (3–40 letters, digits, `_` `.` `-`), **Phone** (a Bangladeshi mobile number such as `01712345678`), **Password** (at least 8 characters with letters and numbers) and confirm it. Tick the terms box.
3. After submitting you are asked for a **6-digit code** sent to your email. It is valid for **10 minutes**, you have **5 attempts**, and you can ask for a new code (**Resend code**) about once a minute (a few times per hour).
   ![SCREENSHOT TO ADD: customer-verify-otp](screenshots/customer-verify-otp.png)
4. If the code does not arrive, check the spam folder and use **Resend code**. If the email address is already registered, log in or reset your password instead.

## 2. Log in, reset password, profile

- **Log in** with your email (or username) and password. After 5 wrong attempts you must wait about 15 minutes.
  ![SCREENSHOT TO ADD: customer-login](screenshots/customer-login.png)
- **Forgot password?** on the login page sends a reset link by email.
- **Profile** (your name in the top bar) lets you change your **name and phone number**. The **Change password** button on the same page changes your password (or use **Forgot password?** if you cannot sign in).
- Your **dashboard** shows active orders, unpaid invoices, balance due and unread messages.
  ![SCREENSHOT TO ADD: customer-dashboard](screenshots/customer-dashboard.png)

## 3. Browse products

**Products** lists the catalogue with a search box and category filter. Open a product for its details and the **Order this product** button. Some products are made to order; stock-only products show only what is in stock.
![SCREENSHOT TO ADD: catalogue-list](screenshots/catalogue-list.png)

## 4. Place a bulk order

1. **My Orders → Place a new order** (or press Order on a product).
   ![SCREENSHOT TO ADD: customer-order-form](screenshots/customer-order-form.png)
2. For each line choose the **product**, **quantity**, and optionally **variant**, **colour**, **size breakdown** (the sizes must add up to the quantity) and **specifications**. **Add another product** adds a line.
3. **Minimum order quantity:** every line must be at least the minimum (default **100 pieces**). If it is lower you see: *"Minimum order quantity is 100 pieces. Please order at least 100 pieces to continue."* (the number follows the company setting).
4. Fill in **Customer / company name**, **Contact number**, **Delivery address**, **Requested delivery date** (today or later) and optional **Notes**.
5. Press **Place order**. You land on the **confirmation slip** and get a notification (and an email if mail is set up). You can place a few orders per minute at most.

## 5. Follow and manage your orders

- **My Orders** lists your orders; filter by status.
- Open an order to see the **progress timeline**, items, deliveries and invoices.
  ![SCREENSHOT TO ADD: customer-order-detail](screenshots/customer-order-detail.png)

| Status | Meaning |
|---|---|
| Placed | We received the order |
| In Production | Work has started |
| Ready | Finished goods are ready |
| Dispatched | On the way |
| Delivered | Received |
| Cancelled | Cancelled (reason shown) |

- **Cancel:** you can cancel your own order **only while it is Placed**. After that, contact us through Messages.
- **Order slip:** open it in the browser or download the PDF.
- **Delivery challan:** download the PDF from the delivery once it exists.

## 6. Track a delivery

**Track Order** is open to everyone. Enter a **tracking code** or **order number**. Guests see only the status, courier, tracking code, quantity and dates. When you are signed in as the order's owner you also see the details and, if a map key is configured, a map. Lookups are limited to about 20 per minute.
![SCREENSHOT TO ADD: tracking-result](screenshots/tracking-result.png)

## 7. Invoices and payments

**Invoices** lists issued invoices (drafts are never shown to you). Open one to see the lines, discount, total, payments received, balance and due date; download the **PDF**. Payment status is *Unpaid*, *Partially Paid*, *Paid* or *Overdue* (issued, unpaid balance, past the due date). Payments are recorded by our team after we receive your money; the portal does not take payments.
![SCREENSHOT TO ADD: customer-invoice-detail](screenshots/customer-invoice-detail.png)

## 8. Messages and notifications

- **Messages:** write to our team; replies appear in the same thread (the page refreshes by itself). Up to about 10 messages per minute.
  ![SCREENSHOT TO ADD: customer-messages](screenshots/customer-messages.png)
- **Notifications** (bell in the top bar) tell you about order changes, invoices and quotations. Mark one or all as read.

## 9. Enquiries: ask for a custom style

Use this when you want something that is not in the catalogue.
1. **Enquiries → New enquiry.** Give a **Title**, an optional **target delivery date** and notes.
2. In the style table add up to 20 rows: **style name**, **garment** (T-shirt, polo, shirt, trouser, jacket, hoodie, other), **quantity**, **fabric**, **colours**, **sizes** and an optional **target price per piece**. Empty rows are ignored.
   ![SCREENSHOT TO ADD: customer-enquiry-form](screenshots/customer-enquiry-form.png)
3. Press **Send enquiry**. Status: *New* → *In review* → *Quoted* → *Accepted* → *Converted to order* (or *Closed*).
4. You can **withdraw** an open enquiry from its page (any quotation still waiting is declined).

## 10. Quotations

When we send a quotation you get a notification and an email.
1. Open **Enquiries → your enquiry → View** next to the quotation (or follow the notification).
   ![SCREENSHOT TO ADD: customer-quotation](screenshots/customer-quotation.png)
2. Check the styles, quantities, **price per piece**, total, **valid-until date** and notes.
3. Choose **Accept quotation** or **Decline** (optional comment). You can answer **once**, and only before the valid-until date. After that date the quotation shows as *Expired*; ask us for a new one.
4. **Accepting does not place an order by itself.** Our team contacts you for the delivery address and contact number, then creates the order for you; it appears under **My Orders** and is linked from the quotation. The usual minimum order quantity applies at that point.
Internal cost sheets and sample notes are never shown to buyers.

## 11. The AI assistant (if enabled)

If the company switched it on, a chat helper can answer questions about **your own** orders, deliveries and invoices (for example "where is order BC-2026-00012?"). It is read-only: it cannot change anything and cannot see other customers' data. If the AI service is unavailable you get a basic keyword answer.

## 12. Keeping your account safe

Use a password you use nowhere else, never share your OTP code, log out on shared computers, and contact us if you see an order you did not place. We never ask for your password by email or message.

## 13. FAQ

| Question | Answer |
|---|---|
| Why was my order refused? | The most common reasons: a line below the minimum quantity, a stock-only product with too little stock, or an invalid phone number or date. |
| Can I change an order after placing it? | Not the items. Cancel it while it is *Placed* and place a new one, or message us. |
| Why can't I cancel? | Production has started or goods have left. Message us. |
| I didn't get the OTP email | Check spam, wait a minute, press Resend. |
| Why do PDFs show "BDT"? | The PDF font cannot print the ৳ sign; amounts are still in Taka. |

## 14. Glossary

**MOQ** minimum order quantity · **Challan** delivery note listing what was sent · **Enquiry** your request for a custom style · **Style** one garment design in an enquiry · **Quotation** our priced offer, valid until a date · **Sample** a trial garment (tracked by our team) · **Invoice** the bill issued for delivered goods.
