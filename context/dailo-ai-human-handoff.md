# Dailo "AI human" handoff (stuck bot conversations)

Status (2026-12-08): **request only, nothing built yet.** Waiting for answers from Dailo / the colleague (see "Open questions"). Next step: once answered, change `rest/public/addLead.php` and the deal card.

## The request (colleague, Georgian, rough)

> დეილოსგან გვინდა რომ გამოვითხოვოთ ისეთი დილები, რომელსაც ვერ უგრძელებს ლაპარაკს, ბოტი ეუბნება რომ გადაგიმოწმებო და რეალურად არაფერს შვება. მსგავსი დილები უნდა შემოვუშვათ ჩვენთან და მერიუკომ ქონვერსეიშენ აიდით დავმეჩავთო და ai human წყაროთი რომელიც იქნება, უნდა გამოვუტანოთ მესენჯერის ნიშანი, რომლითაც იქნება შესაძლებელი გაგრძელდეს საუბარი მენეჯერის მხრიდან.

Meaning:
1. Dailo's bot sometimes can't answer, tells the client "I'll check" and then nothing happens.
2. Dailo should send these stuck conversations to the CRM too.
3. We match them to deals by `conversation_id`: existing deal for that conversation → mark it; none → create a new deal.
4. They get a new source, "AI human".
5. The deal card shows a Messenger icon/button that opens the conversation, so the manager continues the chat personally.

## Facts checked on the server (2026-12-08)

- Dailo posts to `rest/public/addLead.php`; every call is logged in iblock 26 (properties JSON, DEAL_ID, API_RESPONSE).
- Every lead request carries `conversation_id` (2655 of 2655 since 2026-08-05). It's the only ID Dailo sends. Format: Facebook `t_1163792088035481`, Instagram a long base64-like string (`aWdfZAG06MzQw...`).
- Stored on the deal in `UF_CRM_1785332437403`; a repeat request with the same `conversation_id` updates the existing deal (messages refreshed) instead of creating a new one (`leadFindDealByConversationId`).
- 1763 deals titled "Dailo Lead", 1754 have the ID. The 9 without it were not created by the API (no log entry): 6 created by hand Sep–Oct, 3 created 2026-12-08 ~14:05 by user 3 in category 2 with empty fields (probably copies by some BP, not verified).
- API responses so far: 1717 new deal, 938 updated existing, 4 empty body, **1 rejected "phone_number is required"**. So Dailo currently sends only conversations with a phone; stuck conversations will often have no phone, and the phone requirement must be relaxed for them.
- Dailo `source_type` values: Facebook 2405, Instagram 144, Widget 106 (mapped to CRM sources REPEAT_SALE / WEBFORM / UC_TDG7W5).
- No "AI human" source exists in CRM yet.

## Recommendation given

Keep the source as the channel (Facebook/Instagram) and add "AI human" as a separate flag field, not as the source. Changing the source would lose the channel and change the source reports (`crm/deal/reports/leadsReport.php`). The colleague hasn't confirmed yet.

## Open questions

Need from Dailo:
- A flag in the request that the bot got stuck (e.g. `needs_human: true`), ideally plus the client's last unanswered question.
- A ready direct link to the conversation (Facebook and Instagram). `conversation_id` alone isn't enough to open the chat reliably (Business Suite inbox needs page ID + client ID).
- Whether the bot stops replying in that conversation once a manager takes over.

Our side to decide:
- New "AI human" deal: normal distribution (BP 86) or a specific person?
- Existing deal: should its manager get a notification/task that the client is waiting?
- Source vs separate flag (see recommendation).

## Message sent to the colleague (Georgian)

Explained the above and asked the three Dailo questions + two of ours, with the "keep source, separate flag" suggestion.
