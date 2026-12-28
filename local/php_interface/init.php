<?php

// საიტის მყისიერი განახლება პროდუქტის სტატუსის ცვლილებისას
require_once __DIR__ . '/site_webhook.php';

// გაყიდული (WON) დილის სტადიას მხოლოდ ადმინი ცვლის
require_once __DIR__ . '/won_stage_lock.php';

// დილის წყარო: "სააგენტო/აგენტი" ხელით ვერ აირჩევა, ავტომატურად შექმნილი დილის წყარო არ იცვლება (ადმინის გარდა)
require_once __DIR__ . '/deal_source_lock.php';

// აგენტის ლიდის ვადა: შექმნიდან 3 თვის შემდეგ ისევ "Agent Leads" სტადიაზე მყოფი დილის წყარო იცვლება (agent)
require_once __DIR__ . '/agent_lead_expiry.php';

// ბინის გარეშე დილი რეზერვაციაზე / ხელშეკრულებაზე / გაყიდულზე ვერ გადადის
require_once __DIR__ . '/apartment_stage_guard.php';

// ორშაბათის გათავისუფლება 13:00-ზე: კვირა / ორშაბათი დილის ვადები -> ორშაბათი 13:00 (agent BP 6/99/100-ის პაუზებზე)
require_once __DIR__ . '/release_time.php';

// ლიდების გადანაწილება (BP 86, დაილო / საიტი): 12 საათი მხოლოდ სამუშაო დროში, ორშ-შაბ 10:00-20:00 (agent BP 86-ის პაუზებზე)
require_once __DIR__ . '/lead_worktime.php';

// ხელშეკრულების ეტაპი: 5 სამუშაო დღე, მერე დილი ბრუნდება დამუშავებაზე (agent)
require_once __DIR__ . '/contract_deadline.php';

// აბონირების გადასახადი (Dighomi / Green City): დარიცხვა და გადახდები ცალკე სიებში
require_once __DIR__ . '/subscription_fee.php';

// გადახდების სია (23): ღილაკი «Excel (რიცხვებით)» სიის თავში
require_once __DIR__ . '/payments_export_button.php';

// გადახდების სია (23): დილის შეცვლისას პროექტი / ბინა / ხელშეკრულება და სხვა დილის ველები ახალი დილიდან განახლდება
require_once __DIR__ . '/payment_deal_sync.php';

// ჯავშნის ვადის გაგრძელება: ერთ რეზერვაციაზე მხოლოდ ერთხელ + გაგრძელებული ჯავშნის ვადის ამოწურვა (agent)
require_once __DIR__ . '/reservation_extension.php';

// ზარის ჩანაწერები: ჯგუფ 26-ის თანამშრომელი მხოლოდ საკუთარ ზარს უსმენს (crm_show_file.php)
require_once __DIR__ . '/call_record_access.php';

// ავტომატური SMS-ები კლიენტებს (New Depo): ჯავშანი, გადახდები, ვადაგადაცილება (agent)
require_once __DIR__ . '/sms_notifications.php';

// კლიენტის ცვლილება (After Sales დილი, კატ. 2): ღილაკი ტულბარში -> /custom/ownerchange/
require_once __DIR__ . '/owner_change.php';

// გრაფიკის რესტრუქტურიზაცია კალკულატორით (After Sales დილი, კატ. 2): სია 21 + ნუკის ან ადმინის დასტური, ახალი გრაფიკი სიაში 22
require_once __DIR__ . '/restructuring.php';

// ძველი გრაფიკების არქივი: კალკულატორი / რესტრუქტურიზაცია გრაფიკს სანამ შეცვლის, ასლი სიაში "ძველი გრაფიკები"
require_once __DIR__ . '/plan_archive.php';
// აქტივობის ტიპი (ზარი / ოფისში ვიზიტი / ონლაინ შეხვედრა / შეხსენება): დილის ველი ღია აქტივობებიდან, დილების სიისა და კანბანის ფილტრისთვის
require_once __DIR__ . '/activity_type_filter.php';
