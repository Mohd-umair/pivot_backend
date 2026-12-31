<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| In-app help: what a signed-in user can do on each page
|--------------------------------------------------------------------------
| The (?) icon on every page shows the actions of THAT page the user may do;
| the global help (top bar) shows every page. GET /api/v1/me/help builds it
| from the user's permissions, so it never names a role: a role an admin
| creates tomorrow gets correct help the moment it is assigned.
|
| KEEP THIS FILE IN STEP WITH THE CODE (see CLAUDE.md): a change that adds,
| removes or moves what a user can do must update the matching page here in
| the same pull request. The frontend picks the page by the route's
| `data.help` key, which must be one of the keys below.
|
| Page:   key => [title, route, intro, actions]
| Action: text      what the user can do: a short heading in plain words
|         steps      the how-to for someone who has never used the app:
|                    one instruction per line, in order, naming the exact
|                    button or menu as it reads on screen (required)
|         result     what the user sees when it worked (optional)
|         permission one key, or a list (any one is enough); omit it for
|                    something every signed-in user can do
|         company_wide (optional) true when the action needs the permission
|                    on ALL projects (e.g. the Excel import). Admin
|                    permissions are company-wide anyway (catalog flag).
|
| Order: pages appear in the global help in this order.
| Wording: plain English, no "HR / HSE / Medical" labels (manager's rule).
|          Write steps for a reader who knows nothing about the app: say
|          where to click ("the Edit button at the top right"), what to type,
|          and what happens next. One short sentence per step.
*/

return [
    'pages' => [
        'dashboard' => [
            'title' => 'Dashboard',
            'route' => '/dashboard',
            'intro' => 'Your start page. It shows totals for your projects and the workers who need something done first. Open it any time with Dashboard at the top of the left menu.',
            'actions' => [
                [
                    'text' => 'See your workforce at a glance.',
                    'steps' => [
                        'Click Dashboard in the left menu.',
                        'The line under the title shows how many employees are active.',
                        'The Workforce mix card shows how many of them are Labour and how many are Staff.',
                    ],
                    'permission' => 'dashboard.overview.view',
                ],
                [
                    'text' => 'See who is waiting for a screening.',
                    'steps' => [
                        'Find the Medical worklist card on the Dashboard.',
                        'Pre-employment lists the newest joiners who still need a screening. Post-induction lists workers who were inducted and still need one.',
                        'Click Review next to a worker to open the health part of their profile.',
                        'Click "View all" next to a list to open it on the Medical worklist page.',
                    ],
                    'result' => 'A worker leaves the card once their screening is recorded.',
                    'permission' => 'medical.screenings.view',
                ],
                [
                    'text' => 'See whose PPE has expired or expires soon.',
                    'steps' => [
                        'Find the Expiring PPE card on the Dashboard.',
                        'Expired lists PPE that is already out of date. Due soon lists PPE that will expire next.',
                        'Click "View all" next to a list to open it on the Expiring PPE page.',
                    ],
                    'permission' => 'ppe.reports.view',
                ],
                [
                    'text' => 'Give new PPE to a worker on the Expiring PPE card.',
                    'steps' => [
                        'On the Expiring PPE card, click Give PPE next to the worker.',
                        'The Issue PPE page opens with the worker already chosen. Give the PPE there as usual.',
                    ],
                    'result' => 'Once given, that item leaves the card.',
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'See how many ID documents have expired or expire soon.',
                    'steps' => [
                        'Look at the IDs expiring tile at the top of the Dashboard.',
                        'The big number is how many workers have an ID that expires soon. The line under it says how many have expired.',
                    ],
                    'permission' => ['employees.documents.reveal', 'employees.documents.edit'],
                ],
                [
                    'text' => 'Deal with the most urgent workers first (Needs action).',
                    'steps' => [
                        'Find the Needs action card on the Dashboard.',
                        'Workers are listed with the most urgent at the top, with the date that is due or past.',
                        'Click Review next to a worker to open their profile and fix what is missing.',
                        'Click "View all" under a group to see the full list.',
                    ],
                    'permission' => ['safety.inductions.view', 'safety.certificates.view', 'employees.documents.reveal', 'employees.documents.edit'],
                ],
                [
                    'text' => 'See the figures for one project only.',
                    'steps' => [
                        'Click the "All my projects" box in the top bar.',
                        'Head Office, Finance and other offices are under Departments. Building sites are under Projects.',
                        'Choose the one you want. In a long list, type part of its name in the Search box first.',
                        'To see everything again, choose "All my projects".',
                    ],
                    'result' => 'Every number and list on the page now counts that project only.',
                    'permission' => 'dashboard.overview.view',
                ],
                [
                    'text' => 'Check induction compliance.',
                    'steps' => [
                        'Look at the Induction compliance card on the Dashboard.',
                        'The percentage is the share of active workers whose induction is valid or due soon.',
                        'It says On track at 90% or more, Needs attention from 60%, and Critical below 60%.',
                    ],
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'See refreshers and missing inductions.',
                    'steps' => [
                        'Look at the tiles at the top of the Dashboard: Refresher due soon and Refresher overdue.',
                        'If some workers have no induction at all, a yellow warning bar appears at the top of the page.',
                    ],
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'See how many certificates expire soon.',
                    'steps' => [
                        'Look at the Certificates expiring tile at the top of the Dashboard.',
                        'The big number is how many workers have a certificate that expires soon. The line under it says how many have expired.',
                    ],
                    'permission' => 'safety.certificates.view',
                ],
                [
                    'text' => 'Compare your projects.',
                    'steps' => [
                        'Scroll down to the Compliance by project card.',
                        'Click Table or Chart at the top right of the card to switch the view.',
                        'The 8 largest projects show first. Click "View all projects" to see the rest.',
                    ],
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'Find the workers who have no induction.',
                    'steps' => [
                        'On the Induction compliance card, click "See who\'s missing".',
                        'Or, in the yellow warning bar, click View employees.',
                    ],
                    'result' => 'The list of those workers opens, already filtered.',
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'Record an induction.',
                    'steps' => [
                        'Click Record induction at the top right of the Dashboard.',
                        'The induction register opens with the workers who have no induction.',
                        'Tick the workers who attended, then click Record attendance (see the help on that page).',
                    ],
                    'permission' => 'safety.inductions.add',
                ],
                [
                    'text' => 'Download the compliance report.',
                    'steps' => [
                        'Click Export report at the top right of the Dashboard.',
                        'Wait a moment while it says Preparing.',
                    ],
                    'result' => 'An Excel file is saved to your Downloads folder.',
                    'permission' => 'safety.compliance.export',
                ],
                [
                    'text' => 'Import the HR Excel file.',
                    'steps' => [
                        'When the yellow warning bar shows, click Import records in it.',
                        'Or click Tools in the left menu, then Import.',
                        'Follow the steps on the Import page (see the help there).',
                    ],
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
            ],
        ],

        'employees' => [
            'title' => 'Employees',
            'route' => '/employees',
            'intro' => 'The list of all workers and staff on your projects. Open it with Employees in the left menu.',
            'actions' => [
                [
                    'text' => 'Find an employee.',
                    'steps' => [
                        'Click the search box at the top of the list ("Name, employee no or tag code").',
                        'Type part of the name, the employee number (for example 10017) or the helmet tag code.',
                        'Wait a moment. The list updates by itself, you do not need to press Enter.',
                        'The photo next to the name helps you to find the right person. A drawing of a person means that nobody has added a photo yet: with a helmet for people on site, in a suit and tie for staff of a department.',
                    ],
                    'result' => 'Only matching employees stay in the list. Empty the box to see everyone again.',
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Filter the list.',
                    'steps' => [
                        'Use the boxes next to the search: Project, Position, Contract and Status.',
                        'Click a box and tick one or more options.',
                        'Each filter shows as a small tag above the list. Click its x to remove it, or Clear all to remove them all.',
                    ],
                    'result' => 'The list, and the number cards under the page title, show only the matching employees.',
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Open an employee\'s profile.',
                    'steps' => [
                        'Click anywhere on the employee\'s row.',
                        'Or click the eye icon in the Actions column on the right.',
                    ],
                    'result' => 'Their full profile opens. Use your browser\'s Back button to return to the list.',
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Save your favourite filters as a view.',
                    'steps' => [
                        'Set the filters, sorting and columns the way you like.',
                        'Click Views above the list, then "Save current view".',
                        'Type a name for it and save.',
                        'Next time, click Views and pick that name. The x next to a name deletes it.',
                    ],
                    'result' => 'The list comes back exactly as you saved it.',
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Show or hide columns.',
                    'steps' => [
                        'Click Columns above the list.',
                        'Tick a column to show it, or untick it to hide it.',
                        'Click anywhere outside the menu to close it.',
                    ],
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'See induction status in the list.',
                    'steps' => [
                        'Look at the Induction column: Valid, Due soon, Overdue or Missing.',
                        'To list only one status, use the Induction box next to the search.',
                    ],
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'Add a new employee.',
                    'steps' => [
                        'Click Add employee at the top right of the page.',
                        'Fill in the form, one step at a time, and click Next after each step.',
                        'On the last step, click Add employee.',
                    ],
                    'result' => 'The new employee\'s profile opens and they appear in the list.',
                    'permission' => 'employees.list.add',
                ],
                [
                    'text' => 'Edit an employee.',
                    'steps' => [
                        'Find the employee in the list.',
                        'Click the pencil icon in the Actions column.',
                        'Change what you need and save.',
                    ],
                    'permission' => 'employees.list.edit',
                ],
                [
                    'text' => 'Delete an employee.',
                    'steps' => [
                        'Click the employee\'s name in the list to open their profile.',
                        'Click the three dots at the top right, then Delete employee.',
                        'Type the employee number shown in the box, then click Delete employee.',
                    ],
                    'result' => 'The employee is gone from the list.',
                    'permission' => 'employees.list.delete',
                ],
                [
                    'text' => 'Move employees to another project (transfer).',
                    'steps' => [
                        'Tick the box at the left of each employee you want to move.',
                        'A bar appears showing how many are selected. Click Transfer in it.',
                        'Choose the new project and the transfer date. Add a reason if you like.',
                        'Click Transfer.',
                    ],
                    'result' => 'The employees move to the new project, and the move is kept in their project history.',
                    'permission' => 'employees.transfers.add',
                ],
                [
                    'text' => 'Download the list as Excel.',
                    'steps' => [
                        'Set the filters first if you want only some employees.',
                        'Click Export at the top right of the page.',
                    ],
                    'result' => 'An Excel file with every row that matches your filters is saved to your Downloads folder.',
                    'permission' => 'employees.list.export',
                ],
                [
                    'text' => 'Import the HR Excel file.',
                    'steps' => [
                        'Click Import at the top right of the page.',
                        'Follow the steps on the Import page (see the help there).',
                    ],
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
            ],
        ],

        'employees.profile' => [
            'title' => 'Employee profile',
            'route' => '/employees/:id',
            'intro' => 'Everything about one employee on a single page. Open it by clicking an employee in the Employees list, or by searching in the top bar.',
            'actions' => [
                [
                    'text' => 'Read the employee\'s record.',
                    'steps' => [
                        'The top of the page shows the name, employee number, project and photo. Without a photo you see a drawing of a person: with a helmet for people on site, in a suit and tie for staff of a department.',
                        'On the right: Compliance (what is in date and what is missing) and In an emergency (blood group).',
                        'Scroll down for Employment, Personal details and Change history.',
                    ],
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'See which ID documents the employee has.',
                    'steps' => [
                        'Open the ID documents section.',
                        'Each row shows the document, its expiry date and the last digits of the number.',
                    ],
                    'permission' => 'employees.documents.view',
                ],
                [
                    'text' => 'See who to call in an emergency.',
                    'steps' => [
                        'The main contact is on the right, under In an emergency.',
                        'All contacts are in the Emergency contacts section.',
                    ],
                    'permission' => 'employees.contacts.view',
                ],
                [
                    'text' => 'See the projects the employee worked on.',
                    'steps' => [
                        'Open the Project assignments section.',
                        'The newest project is at the top, with the date it started.',
                    ],
                    'permission' => 'employees.transfers.view',
                ],
                [
                    'text' => 'Fill in what is missing.',
                    'steps' => [
                        'If the record is not complete, a yellow bar says "Profile incomplete. Still to fill in".',
                        'Click a part name in that bar.',
                    ],
                    'result' => 'The page jumps to that section so you can fill it in.',
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Open or fold a section.',
                    'steps' => [
                        'Click the title of a lower section (for example Change history) to open or fold it.',
                    ],
                    'result' => 'The page remembers your choice next time.',
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Use the helmet tag code.',
                    'steps' => [
                        'Find the Helmet tag card.',
                        'Click the copy icon to copy the code.',
                        'Click the code itself to open the emergency card that a helmet scan shows.',
                    ],
                    'permission' => 'employees.list.view',
                ],
                [
                    'text' => 'Change personal details or the photo.',
                    'steps' => [
                        'To change details, click Edit at the top right, change the fields, and click Save changes on the last step.',
                        'To change the photo, drop a picture on the photo box, or click it and choose a file.',
                    ],
                    'permission' => 'employees.list.edit',
                ],
                [
                    'text' => 'Add an emergency contact.',
                    'steps' => [
                        'In Emergency contacts, click Add contact.',
                        'Type the name and the phone number, and click Save.',
                        'Tick "Primary contact" for the person to show on the helmet emergency card.',
                    ],
                    'permission' => 'employees.contacts.add',
                ],
                [
                    'text' => 'Change an emergency contact.',
                    'steps' => [
                        'In Emergency contacts, click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'employees.contacts.edit',
                ],
                [
                    'text' => 'Remove an emergency contact.',
                    'steps' => [
                        'In Emergency contacts, click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'employees.contacts.delete',
                ],
                [
                    'text' => 'Add an ID document (passport, Emirates ID, visa).',
                    'steps' => [
                        'Open the ID documents section and click Add document.',
                        'Choose the document type, then type the number, issue date and expiry date.',
                        'Drop the scan in the upload box, or click the box and choose the file. A passport needs two images: the front side and the back side.',
                        'Click Save.',
                    ],
                    'permission' => 'employees.documents.add',
                ],
                [
                    'text' => 'Change an ID document.',
                    'steps' => [
                        'In the ID documents section, click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'employees.documents.edit',
                ],
                [
                    'text' => 'Remove an ID document.',
                    'steps' => [
                        'In the ID documents section, click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'employees.documents.delete',
                ],
                [
                    'text' => 'Passport images: front and back.',
                    'steps' => [
                        'A passport needs two images: the front side and the back side.',
                        'To change an image, open the passport with the pencil icon and drop the new image on that side.',
                        'An image can be replaced but not removed.',
                    ],
                    'permission' => 'employees.documents.edit',
                ],
                [
                    'text' => 'Move the employee to another project (transfer).',
                    'steps' => [
                        'Click the three dots at the top right, then "Transfer to another project".',
                        'Or click Transfer in the Project assignments section.',
                        'Choose the new project and the date, add a reason if you like, and click Transfer.',
                    ],
                    'result' => 'The old assignment ends the day before, and the new one starts on the date you chose.',
                    'permission' => 'employees.transfers.add',
                ],
                [
                    'text' => 'Delete the employee.',
                    'steps' => [
                        'Click the three dots at the top right, then Delete employee.',
                        'Type the employee number shown in the box. The Delete employee button works only when the number is right.',
                        'Click Delete employee.',
                    ],
                    'result' => 'The employee list opens, without this employee.',
                    'permission' => 'employees.list.delete',
                ],
                [
                    'text' => 'See full passport, Emirates ID and visa numbers.',
                    'steps' => [
                        'Numbers are hidden (only the last digits show).',
                        'In the ID documents section, click the eye icon next to a number to show it in full.',
                        'Click it again to hide it. Every time you show a number, it is recorded.',
                    ],
                    'permission' => 'employees.documents.reveal',
                ],
                [
                    'text' => 'See the inductions of the employee.',
                    'steps' => [
                        'Scroll down to the Induction & training section and click its title to open it.',
                        'The Inductions part lists what has been recorded.',
                    ],
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'See the certificates of the employee.',
                    'steps' => [
                        'Scroll down to the Induction & training section and click its title to open it.',
                        'The Certificates part lists what has been recorded.',
                    ],
                    'permission' => 'safety.certificates.view',
                ],
                [
                    'text' => 'See the violations of the employee.',
                    'steps' => [
                        'Scroll down to the Induction & training section and click its title to open it.',
                        'The Violations part lists what has been recorded.',
                    ],
                    'permission' => 'safety.violations.view',
                ],
                [
                    'text' => 'See the incidents the employee was in.',
                    'steps' => [
                        'Scroll down to the Induction & training section and click its title to open it.',
                        'The Incidents part lists what has been recorded.',
                    ],
                    'permission' => 'safety.incidents.view',
                ],
                [
                    'text' => 'Record an induction.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click Record induction.',
                        'Fill in the box that opens and click Save. The date cannot be after today.',
                    ],
                    'permission' => 'safety.inductions.add',
                ],
                [
                    'text' => 'Change an induction.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'safety.inductions.edit',
                ],
                [
                    'text' => 'Delete an induction.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'safety.inductions.delete',
                ],
                [
                    'text' => 'Record a certificate.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click Add certificate.',
                        'Fill in the box that opens and click Save. The date cannot be after today.',
                    ],
                    'permission' => 'safety.certificates.add',
                ],
                [
                    'text' => 'Change a certificate.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'safety.certificates.edit',
                ],
                [
                    'text' => 'Delete a certificate.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'safety.certificates.delete',
                ],
                [
                    'text' => 'Record a violation.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click Record violation.',
                        'Fill in the box that opens and click Save. The date cannot be after today.',
                    ],
                    'permission' => 'safety.violations.add',
                ],
                [
                    'text' => 'Change a violation.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'safety.violations.edit',
                ],
                [
                    'text' => 'Delete a violation.',
                    'steps' => [
                        'Open the Induction & training section.',
                        'Click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'safety.violations.delete',
                ],
                [
                    'text' => 'See the PPE given to the worker.',
                    'steps' => [
                        'Scroll down to the PPE section and click its title to open it.',
                        'Each row shows the date, whether it was new or transferred, the project and the items with their sizes.',
                    ],
                    'permission' => ['ppe.given.view', 'safety.worker-ppe.view'],
                ],
                [
                    'text' => 'Give PPE to the worker.',
                    'steps' => [
                        'Open the PPE section and click Issue PPE.',
                        'Choose the issue type, the date and the Reason (for example First issue or Damaged).',
                        'If the worker pays for it, a Deduction amount (AED) box appears: type the amount, or leave it empty to use the usual amount shown.',
                        'To fill the items in one go, choose a kit in Standard kit. Its items appear below: change or remove any of them.',
                        'Choose each item, its Colour / size (or type the Size) and the quantity. Click Add item for more lines.',
                        'Click Save. If an item is still valid, a message says until when: tick Give anyway and click Save again only if the worker really needs a new one.',
                    ],
                    'result' => 'The PPE appears in the list with its reason, and what the worker pays if anything.',
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'Change a PPE record of the worker.',
                    'steps' => [
                        'Open the PPE section and click the pencil icon on the row.',
                        'Change what is wrong and click Save.',
                    ],
                    'permission' => 'ppe.given.edit',
                ],
                [
                    'text' => 'Delete a PPE record of the worker.',
                    'steps' => [
                        'Open the PPE section and click the bin icon on the row.',
                        'Click Delete to confirm.',
                    ],
                    'permission' => 'ppe.given.delete',
                ],
                [
                    'text' => 'Issue or replace the helmet QR tag.',
                    'steps' => [
                        'Find the Helmet tag card.',
                        'No tag yet: click Issue tag.',
                        'Helmet lost: click the three dots on the card, then "New code (helmet lost)".',
                    ],
                    'permission' => 'qr.tags.add',
                ],
                [
                    'text' => 'Print the helmet QR tag.',
                    'steps' => [
                        'Find the Helmet tag card.',
                        'Click Print tag.',
                    ],
                    'permission' => 'qr.tags.print',
                ],
                [
                    'text' => 'Stop a helmet QR tag from working.',
                    'steps' => [
                        'Find the Helmet tag card.',
                        'Click the three dots on the card, then Revoke tag.',
                    ],
                    'permission' => 'qr.tags.delete',
                ],
                [
                    'text' => 'See whether the employee is fit to work.',
                    'steps' => [
                        'Scroll down to the Health section and click its title to open it.',
                        'It shows the latest fitness result and date for each screening.',
                    ],
                    'permission' => ['medical.summary.view', 'medical.screenings.view'],
                ],
                [
                    'text' => 'Read the screenings of the employee.',
                    'steps' => [
                        'Scroll down to the Health section and click its title to open it.',
                        'Find Screenings.',
                        'Opening this section is recorded, because the data is confidential.',
                    ],
                    'permission' => 'medical.screenings.view',
                ],
                [
                    'text' => 'Read the diseases of the employee.',
                    'steps' => [
                        'Scroll down to the Health section and click its title to open it.',
                        'Find Diseases.',
                        'Opening this section is recorded, because the data is confidential.',
                    ],
                    'permission' => 'medical.diseases.view',
                ],
                [
                    'text' => 'Read the health register.',
                    'steps' => [
                        'Scroll down to the Health section and click its title to open it.',
                        'Find Health register.',
                        'Opening this section is recorded, because the data is confidential.',
                    ],
                    'permission' => 'medical.register.view',
                ],
                [
                    'text' => 'Record a screening.',
                    'steps' => [
                        'Open the Health section.',
                        'Click Record screening.',
                        'Fill in the box that opens and click Save.',
                    ],
                    'permission' => 'medical.screenings.add',
                ],
                [
                    'text' => 'Change a screening.',
                    'steps' => [
                        'Open the Health section.',
                        'Click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'medical.screenings.edit',
                ],
                [
                    'text' => 'Delete a screening.',
                    'steps' => [
                        'Open the Health section.',
                        'Click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'medical.screenings.delete',
                ],
                [
                    'text' => 'Record a disease.',
                    'steps' => [
                        'Open the Health section.',
                        'Click Add disease.',
                        'Fill in the box that opens and click Save.',
                    ],
                    'permission' => 'medical.diseases.add',
                ],
                [
                    'text' => 'Change a disease.',
                    'steps' => [
                        'Open the Health section.',
                        'Click the pencil icon on the row.',
                        'Change what you need and click Save.',
                    ],
                    'permission' => 'medical.diseases.edit',
                ],
                [
                    'text' => 'Delete a disease.',
                    'steps' => [
                        'Open the Health section.',
                        'Click the bin icon on the row and confirm.',
                    ],
                    'permission' => 'medical.diseases.delete',
                ],
                [
                    'text' => 'Open or change the health register.',
                    'steps' => [
                        'Open the Health section.',
                        'Click Open register, or Edit if it already exists.',
                        'Fill in the box that opens and click Save.',
                    ],
                    'permission' => 'medical.register.edit',
                ],
            ],
        ],

        'employees.form' => [
            'title' => 'Add or edit employee',
            'route' => '/employees/new',
            'intro' => 'A form in a few steps for one employee. Open it with Add employee on the Employees page, or Edit on a profile.',
            'actions' => [
                [
                    'text' => 'Add a new employee.',
                    'steps' => [
                        'Step 1, Personal details: type the employee number, full name, contract type and other details. Fields marked * are required.',
                        'Identity documents: add the passport (front and back images) and Emirates ID. This step shows only if you may add ID documents.',
                        'Emergency contacts: add at least one person to call (you can skip this). This step shows only if you may add contacts.',
                        'Last step, Assignment: choose the project, joining date and position.',
                        'Click Next after each step, and Add employee on the last one.',
                    ],
                    'result' => 'The employee is saved and their profile opens.',
                    'permission' => 'employees.list.add',
                ],
                [
                    'text' => 'Change an employee\'s details.',
                    'steps' => [
                        'Open the employee\'s profile and click Edit at the top right.',
                        'Go to the step you need with Next and Back, and change the fields.',
                        'Click Save changes on the last step.',
                        'The employee number cannot be changed. To change the project, use Transfer on the profile.',
                    ],
                    'permission' => 'employees.list.edit',
                ],
            ],
        ],

        'org-chart' => [
            'title' => 'Organisation chart',
            'route' => '/org-chart',
            'intro' => 'The posts a project needs, who is in each, and who works under whom: staff, foremen and charge hands, each with a photo. Open it with Organisation, then Organisation chart, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the chart of a project.',
                    'steps' => [
                        'Choose the project in the project list at the top of the app, or click its name on this page.',
                        'The left menu is hidden here, so that the chart has more room. Click the three lines at the top left to open it.',
                        'Every box is one post. A post with somebody in it shows their photo, name and designation. The line above a box goes to the post it works under.',
                        'A drawing of a person means that nobody has added a photo yet: with a helmet for people on site, in a suit and tie for staff of a department. Add the photo on the page of the employee.',
                        'A grey box with On leave means the person is on leave now.',
                        'A striped box with a dashed edge and the word Vacant is a post that nobody holds yet.',
                        'When somebody is transferred to another project or leaves the company, their post stays on the chart as a vacant post. It says Was and their name, and everybody under it stays where they are.',
                        'Boxes side by side with one bar above and one below them are people who lead the same team together.',
                        'A red dashed line with an arrow goes from a second manager to somebody who also coordinates with them.',
                        'In a big team the blocks stand in rows from top to bottom: first the departments above the towers, then the towers, then the departments below the towers, then the night shift.',
                        'The number at the right of a box is how many people are below. Click it to close or open that part. Open all and Close all do it for the whole chart.',
                    ],
                    'result' => 'Leave, transfers and people who left show on the chart by themselves.',
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'See the standard structure of the company as a chart.',
                    'steps' => [
                        'In the project list at the top of the app, choose the first line, so that no single project is chosen.',
                        'The page says Standard structure of the company. Every box is a designation, and the line above a box goes to the designation it normally works under.',
                        'Under the name of a designation you see how many people have it now, how many posts it has on the charts, and how many of those posts are vacant. All filled means every post has somebody in it; No posts means no chart has a post of it.',
                        'The numbers count only the projects whose chart you may open.',
                        'The designations at the top stand in the middle. Under them the structure splits into its parts, for example one for each department: a designation that has others under it, with everything below it as one list.',
                        'The parts stand in rows, as many side by side as your screen has room for, so that you can read the names when the page opens. Scroll down to see the next rows.',
                        'Every part has a colour of its own. The colours are given by themselves; the designations at the top, and a designation with nobody under it, keep the plain colour.',
                        'No line yet, on the right, lists the designations for which nobody has chosen under whom they work. They are not on the drawing.',
                        'The number at the right of a box is how many designations are below. Click it to close or open that part.',
                        'Nothing can be changed here: the lines are set on the page Standard structure.',
                        'To open the chart of one project, click its name after Choose a project.',
                    ],
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'See a sample of the chart for a project that has no posts yet.',
                    'steps' => [
                        'Choose the project in the project list at the top of the app, or click its name on this page.',
                        'When its chart has no posts, the page says This chart has no posts yet, and draws the standard structure of the company in pale boxes, each part in its own colour.',
                        'It is only a sample: nothing of it is saved for the project, and no post is vacant because of it.',
                        'A line such as 2 people here under a designation is how many people of this project have that designation now.',
                        'Not in the standard structure names the designations of people of this project that the sample has no box for.',
                        'To make the real chart, click Staff requirement (you see the button when you may open that page) and type how many posts of each designation the project needs.',
                    ],
                    'result' => 'As soon as the chart has its first post, the sample is gone and the page shows the chart of the project.',
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'See how many posts each position has, and how many are filled and vacant.',
                    'steps' => [
                        'Click Posts at the top of the page.',
                        'The first line says how many posts the chart has, how many are filled and how many are vacant.',
                        'The list has one row for every position: Posts is how many the chart has, Filled is how many have somebody in them, Vacant is how many nobody holds. The positions with the most vacant posts come first.',
                        'If the project has packages, choose one under Package to count only the posts of that package.',
                        'If the project has towers, choose one under Tower to count only the posts of that tower.',
                        'Click Close.',
                    ],
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'See for which vacant posts somebody must come from outside the project.',
                    'steps' => [
                        'Click Posts at the top of the page.',
                        'Not placed yet is how many people of this project with that position have no post on the chart yet. They can take a vacant post.',
                        'To find is how many vacant posts are left after that. For those, somebody must come from another project or be recruited.',
                    ],
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'See one package only.',
                    'steps' => [
                        'If the project has packages, their names stand in a row above the towers. Click the name of a package. The number is how many people work in it; vacant posts are counted apart.',
                        'The chart shows the posts of that package only, and the row below shows the towers of that package.',
                        'Click All packages to see the whole project again.',
                    ],
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'See one tower only.',
                    'steps' => [
                        'Click the name of the tower above the chart. The number is how many people work there; vacant posts are counted apart.',
                        'Click All towers to see the whole project again.',
                    ],
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'See only some positions, only people on leave, or only labour or staff.',
                    'steps' => [
                        'At the top, open Position, Status or Contract and tick what you want to see. You can tick more than one, and use the three together.',
                        'The chart shows only the people who match. The managers above them stay in a pale box with a dashed line, so that you see who they work under.',
                        'Click Clear filters to see everybody again.',
                    ],
                    'result' => 'The number of people above the chart counts only those who match.',
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'Find a person on the chart.',
                    'steps' => [
                        'Type a name or employee number in the Find a person box. For a vacant post type the name of the post.',
                        'Click the person in the list. The chart moves to their box and marks it.',
                    ],
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'Make the chart bigger or smaller.',
                    'steps' => [
                        'Click the plus or minus above the chart. Click Fit to see the full width.',
                        'Or put the mouse on the chart and turn the mouse wheel: away from you makes it bigger, towards you makes it smaller. The spot under the mouse stays where it is.',
                        'Hold the empty space of the chart with the mouse and pull to move it.',
                    ],
                    'permission' => 'org-chart.chart.view',
                ],
                [
                    'text' => 'Put people on the chart.',
                    'steps' => [
                        'Look at the Not placed yet list on the right. It has the people of this project who have no place yet. The Not placed yet button at the top hides the list or shows it again.',
                        'If the list is long, use Position, Status or Contract at the top. They make this list shorter too.',
                        'Tick one or more people who work under the same person, then click Place.',
                        'Under Works under, choose their manager. For the head of the project choose Top of the chart (head of the project).',
                        'Choose the package, the tower, the department and the shift if you use them, then click Save. When you choose a tower, Package fills in by itself with the package of that tower.',
                    ],
                    'result' => 'The people move from the list to the chart. Each of them gets a post of their own position.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Change who somebody works under, or their package or tower.',
                    'steps' => [
                        'Click the box of the person.',
                        'Change Works under, Package, Tower, Department or Shift. Somebody in a tower is in the package of that tower, so Package can only be changed when Tower says Whole project.',
                        'Everybody under them moves with them. To give the whole team the same package, tower, department and shift too, tick Also for everybody under them.',
                        'Click Save.',
                    ],
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Move somebody with the mouse (drag and drop).',
                    'steps' => [
                        'Put the mouse on the name in the box of the person, hold the left mouse button down and move the mouse. A small dark label with their name follows the mouse. This works with a mouse, not with a finger on a touch screen.',
                        'Move the mouse onto the box of the person they should work under. That box gets a blue frame. If the box is out of sight, hold the mouse near the edge of the chart and the chart moves along.',
                        'Let the mouse button go. A popup opens, and Works under already shows the person you chose. Nothing is saved yet.',
                        'Check Package, Tower, Department and Shift, then click Save. Click Cancel to leave everything as it was.',
                        'In the same way you can take a name from the Not placed yet list onto a box. If several people are ticked in the list and you take one of them, all the ticked people come along.',
                        'A box gets no blue frame if the person works under it already, or if it is their own box or a box of their own team. To stop while the button is still down, press Esc.',
                    ],
                    'result' => 'After Save the person stands under the new manager, and everybody under them moves with them.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Show that two or more people lead a team together.',
                    'steps' => [
                        'First put all of them under the same person, or all at the top of the chart.',
                        'Click the box of the second person.',
                        'Under Leads together with, choose the first person, then click Save. Do the same for a third or fourth person.',
                        'To end it, click the box, choose Nobody under Leads together with, and click Save.',
                    ],
                    'result' => 'Their boxes stand side by side, and the people under any of them hang under the whole row.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Show a second manager with a red dashed line.',
                    'steps' => [
                        'Click the box of the person who has a second manager.',
                        'Under Also coordinates with, choose the second manager, then click Save.',
                        'To take the line away, choose Nobody under Also coordinates with, and click Save.',
                    ],
                    'result' => 'A red dashed line goes from the second manager to this person. Works under stays the main manager, so the person does not move.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Make the chart of the posts the project needs first, before anybody is in them.',
                    'steps' => [
                        'Click Add posts at the bottom of the Not placed yet list.',
                        'Under Position, choose the designation the post needs. Type a few letters in the search box of the list to find it.',
                        'Leave Name of the post empty, unless the post has a name of its own, for example Foreman Tower A. If the position is not in the list, choose Not in the list (type a name below) and type the name there.',
                        'Under How many posts, type how many of this post the project needs, for example 10 for ten foremen. You can add up to 50 at a time.',
                        'Under Works under, choose the post above it. Choose the package, the tower, the department and the shift if you use them.',
                        'For a post of a package that belongs to no tower, for example the manager of the package, choose the package under Package and leave Tower on Whole project.',
                        'Click Save.',
                    ],
                    'result' => 'The chart shows a striped box with the word Vacant for every post. You can add more posts under a vacant post, so the whole chart can be ready before the people come.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Give a vacant post to somebody, change it, or remove it.',
                    'steps' => [
                        'Click the striped box of the post.',
                        'To give it to somebody: under Give the post to, choose the person, then click Save. The list has the people from Not placed yet; those with the position of the post come first. If you see the button Choose a person there instead, you may choose from the whole company.',
                        'To change it: change Position, Name of the post, Works under, Package, Tower, Department or Shift, then click Save.',
                        'To remove it: click Remove the post, and confirm with Remove the post.',
                    ],
                    'result' => 'The person is in the post now, and everybody under the post works under them. When a post is removed, the people under it go back to Not placed yet.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Take somebody out of their post. The post stays on the chart.',
                    'steps' => [
                        'Click the box of the person.',
                        'Click Empty the post, and confirm with Empty the post.',
                    ],
                    'result' => 'The person goes back to Not placed yet. Their post stays on the chart as a vacant post, and everybody under it stays where they are. Their employee record does not change.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Remove a post from the chart.',
                    'steps' => [
                        'Click the box of the post.',
                        'Click Remove the post, and confirm with Remove the post.',
                    ],
                    'result' => 'The post is gone. The person who was in it and everybody under it go back to Not placed yet. Their employee records do not change.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Give a vacant post to somebody from any project of the company.',
                    'steps' => [
                        'Click the striped box of the post, then click Choose a person.',
                        'The list has everybody in the company with the position of the post. For each one you see Project now (where they work today), Status (for example On leave) and Post now (the post they hold on a chart, with its project and its package).',
                        'First come the people of this project who wait for a post, then the people with Not on any chart, who hold no post on the chart of any project yet, then the others. The app does not decide who is free: check, and choose.',
                        'Type under Name or employee number to find somebody. Switch on Other positions too when somebody with another designation takes the post.',
                        'Click Choose beside the person, then click Save.',
                    ],
                    'result' => 'The person is in the post on this chart. Their project is not changed here: it changes when the transfer is made in the ERP, and until then their box shows the code of their own project. Somebody who holds a post on the chart of another project stays in that post too.',
                    'permission' => 'org-chart.candidates.view',
                ],
                [
                    'text' => 'Add somebody who belongs to another project.',
                    'steps' => [
                        'Click From another project at the bottom of the Not placed yet list.',
                        'Type the name or employee number, and click the person.',
                        'Choose who they work under here, then click Save.',
                    ],
                    'result' => 'Their box shows the code of their own project. They stay on this chart until you empty or remove their post.',
                    'permission' => 'org-chart.chart.edit',
                ],
                [
                    'text' => 'Fill the chart from Excel.',
                    'steps' => [
                        'Click Upload Excel at the top, then Download the list of people. It has everybody of this project.',
                        'In the Reports to column write the employee number of the manager. For the head of the project write TOP.',
                        'Package, Tower, Department and Shift can stay empty. The packages, towers and departments must already be on the page Project setup (Projects, in the left menu).',
                        'Somebody in a tower is in the package of that tower, so write a Package only for somebody without a tower.',
                        'Vacant posts are not in the list. Add them on the chart itself. Somebody who works under a vacant post has an empty Reports to, and stays where they are.',
                        'Save the file, drop it in the box and click Check file. You see how many people are new or changed, and the rows with a problem.',
                        'Click Save chart.',
                    ],
                    'result' => 'People without a number in Reports to stay as they are, so you can upload the list in parts.',
                    'permission' => 'org-chart.chart.import',
                ],
            ],
        ],

        'org-chart.setup' => [
            'title' => 'Project setup',
            'route' => '/towers',
            'intro' => 'How a project is divided: its packages, its towers, its departments (such as QA/QC, HSE or Planning) and its work areas. The organisation chart uses the first three, the daily manpower records use the work areas. Open it with Projects, then Project setup, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the packages, towers and departments of a project.',
                    'steps' => [
                        'Choose the project in the project list at the top of the app. On the page Projects you can also click Set up at the end of the row of the project.',
                        'The page has three lists: Packages, Towers and Departments.',
                        'People is how many people on the chart are in that package, tower or department.',
                        'When you may also see work areas, a fourth list, Work areas, is at the bottom: the places on site where the foremen\'s teams work, with the package and the tower of each. It is the same list as on the page Work areas (Attendance, in the left menu), with the same buttons: Add work area, the pencil and the bin.',
                    ],
                    'permission' => 'org-chart.towers.view',
                ],
                [
                    'text' => 'Add a package.',
                    'steps' => [
                        'A package is a part of the project that one team builds: one tower, or several buildings together, for example the retail blocks and the basements. A project that is built as one piece needs no packages.',
                        'Click Add package.',
                        'Type the name, for example Package T1.',
                        'Under Towers of this package, tick the towers that are part of it. You can also leave it empty and choose the package on each tower later.',
                        'Click Add package.',
                    ],
                    'result' => 'The package is in the list with its towers. On the organisation chart its name stands in a row above the towers, and every post of its towers belongs to it.',
                    'permission' => 'org-chart.towers.add',
                ],
                [
                    'text' => 'Add a tower.',
                    'steps' => [
                        'Click Add tower.',
                        'Type the name as the site calls it, for example Tower 1.',
                        'If the project has packages, choose the package of the tower under Package, or leave No package.',
                        'Click Add tower.',
                    ],
                    'result' => 'A project of villas needs no towers.',
                    'permission' => 'org-chart.towers.add',
                ],
                [
                    'text' => 'Put a tower in a package, or take it out.',
                    'steps' => [
                        'In the list Towers, click the pencil at the end of the row of the tower.',
                        'Under Package, choose the package, or No package, and click Save.',
                        'To do it for several towers at once: in the list Packages, click the pencil of the package, tick the towers under Towers of this package, and click Save.',
                        'A tower is part of one package only: a tower you tick in one package leaves the package it was in.',
                    ],
                    'result' => 'The posts of the tower on the organisation chart move to the new package with it.',
                    'permission' => 'org-chart.towers.edit',
                ],
                [
                    'text' => 'Add a department of the project.',
                    'steps' => [
                        'A department is a group of people of this project who work together, for example QA/QC, HSE, Planning or Engineering. The chart draws each one as a coloured block with its name on top.',
                        'It is not a designation: Project Manager or Secretary are posts on the chart, not departments.',
                        'Click Add department.',
                        'Type the name, for example Engineering, and choose a colour.',
                        'Under Row on the chart, choose Above the towers or Below the towers. In a big team the blocks stand in rows: departments above, then the towers, then departments below, then the night shift.',
                        'Click Add department.',
                    ],
                    'result' => 'People of this department stand in a block of that colour on the chart, in the row you chose.',
                    'permission' => 'org-chart.towers.add',
                ],
                [
                    'text' => 'Change a package, a tower or a department.',
                    'steps' => [
                        'Click the pencil at the end of the row.',
                        'Change the name, the colour, the Row on the chart of a department (Above the towers or Below the towers), or the Order (1 comes first), and click Save.',
                        'When the work in a package or a tower is finished, choose Not in use under Status. It is not offered for new people any more.',
                    ],
                    'permission' => 'org-chart.towers.edit',
                ],
                [
                    'text' => 'Delete a package, a tower or a department added by mistake.',
                    'steps' => [
                        'Click the bin at the end of the row, then click Delete.',
                        'If people or vacant posts are still in it, move them on the chart first.',
                        'A package that still has towers cannot be deleted: take its towers out of the package first.',
                    ],
                    'permission' => 'org-chart.towers.delete',
                ],
            ],
        ],

        'org-chart.structure' => [
            'title' => 'Standard structure',
            'route' => '/standard-structure',
            'intro' => 'One list for the charts of all projects: which designations the charts show, and under which designation each one normally works. Open it with Organisation, then Standard structure, in the left menu.',
            'actions' => [
                [
                    'text' => 'See which designations the charts show, and under which designation each one normally works.',
                    'steps' => [
                        'People is how many people of the company have the designation. On the chart is how many of them the charts show.',
                        'Normally works under is the standard structure of the company, for example Foreman under Site Engineer. Draft beside it means the app filled it in and nobody has checked it yet.',
                    ],
                    'permission' => 'org-chart.designations.view',
                ],
                [
                    'text' => 'Show or hide a designation on all charts.',
                    'steps' => [
                        'Type the designation under Search a designation.',
                        'In the Show column choose Always or Never.',
                        'Automatic shows staff, foremen and charge hands, but no labour.',
                    ],
                    'result' => 'It is saved at once, for the charts of all projects.',
                    'permission' => 'org-chart.designations.edit',
                ],
                [
                    'text' => 'Set the standard structure: under which designation each one normally works.',
                    'steps' => [
                        'Click Fill in a draft. The app fills in the designations that the sample chart of the company has, for example Foreman under Site Engineer, and writes Draft beside each one. What somebody chose before is not changed.',
                        'Switch on Drafts only and check each line. When it is right, click the tick at the end of the row.',
                        'When it is wrong or empty, click the pencil at the end of the row, choose the right designation under Works under, and click Save.',
                        'For the top of the structure, for example the Project Director, choose Nobody (top of the chart).',
                    ],
                    'result' => 'One list for all projects. When numbers are typed on Staff requirement, each new post goes under a post of the designation it normally works under.',
                    'permission' => 'org-chart.designations.edit',
                ],
            ],
        ],

        'org-chart.requirement' => [
            'title' => 'Staff requirement',
            'route' => '/staff-requirement',
            'intro' => 'How many posts of each designation a project needs. Type the numbers, and the app makes the chart of the project by itself. A project that is divided into packages has its numbers for each package. Open it with Projects, then Staff requirement, in the left menu.',
            'actions' => [
                [
                    'text' => 'See how many posts a project has, filled and vacant.',
                    'steps' => [
                        'Choose the project in the project list at the top of the app.',
                        'Needed is how many posts of that designation the chart of the project has. Filled is how many have a person in them, Vacant how many wait for one.',
                        'People in the company is how many people have this designation now, on any project. Not on any chart is how many of them hold no post on the chart of any project yet. Most of them work on a project already, so this number does not say who is free.',
                        'The list has staff, foremen and charge hands, in the order of the standard structure. Type a name under Search a designation to find one, or switch on Only with a number.',
                        'When the project has packages, buttons above the list show Whole project, each package and No package, each with its number of posts. Whole project is the total of all of them. Click a package to see its numbers only.',
                    ],
                    'permission' => 'org-chart.requirement.view',
                ],
                [
                    'text' => 'Make the chart of a project from numbers.',
                    'steps' => [
                        'In the Needed column, type how many the project needs beside each designation, for example 1 beside Project Manager and 8 beside Foreman.',
                        'Click Save and make the chart.',
                        'The app adds a vacant post for each one and opens the chart. Each post stands under a post of the designation in the Works under column. When there are several, the posts are shared out evenly: 12 foremen under 3 site engineers are 4 each.',
                        'On the chart, drag a post onto another one when it should stand somewhere else, and click a vacant post to put a person in it.',
                    ],
                    'result' => 'Not chosen in the Works under column means the designation has no place in the standard structure yet: its posts go to the top of the chart. It is set on the page Standard structure (Organisation, in the left menu).',
                    'permission' => 'org-chart.requirement.edit',
                ],
                [
                    'text' => 'Type the numbers of each package, when the project has packages.',
                    'steps' => [
                        'Packages are made on Project setup (Projects, in the left menu). When the project has any, buttons show above the list: Whole project, one for each package, and No package.',
                        'Click the package, for example Package T1. The Needed column now holds the numbers of that package only.',
                        'Type the numbers and click Save and make the chart. The new posts are in that package: on the chart they show when you click the button of the package. The page stays open for the next package.',
                        'Click the next package and do the same. For posts of the whole project that are in no package, such as the Project Director, click No package.',
                        'Whole project shows the total. Its numbers cannot be typed there: they change when the numbers of a package change.',
                    ],
                    'result' => 'A new post stands under a post of its own package, for example a foreman of Package T1 under a site engineer of Package T1. When the package has no post above it yet, it stands under a post that is in no package.',
                    'permission' => 'org-chart.requirement.edit',
                ],
                [
                    'text' => 'Change the numbers later.',
                    'steps' => [
                        'When the project has packages, click the package first (or No package).',
                        'Type the new number in the Needed column and click Save and make the chart.',
                        'A higher number adds vacant posts. The posts that are there stay where they are.',
                        'A lower number takes vacant posts off the chart: click Take off to confirm. Whoever stood under such a post moves to another post of the same designation, or up to the post above it when there is no other.',
                        'A post with a person in it is never taken off. To go lower, first take the person out of the post on the chart (click the box, then Empty the post).',
                    ],
                    'permission' => 'org-chart.requirement.edit',
                ],
            ],
        ],

        'attendance.daily' => [
            'title' => 'Daily attendance',
            'route' => '/attendance/daily',
            'intro' => 'Who worked on a day, with the time in, the time out and the hours. It is filled from the punch machines by itself, and a missing time is taken from the timekeeper\'s record in the ERP. Open it with Attendance, then Daily attendance, in the left menu.',
            'actions' => [
                [
                    'text' => 'See who worked on a day.',
                    'steps' => [
                        'Choose the day in the Date box. It opens on today.',
                        'Choose the project in the project list at the top of the app, or leave it on all projects.',
                        'Each row is one person. In is their first punch and Out is their last punch. When the ERP has a different out, the ERP out is used. Hours is the time between In and Out. No break is taken off.',
                        'Still in means the day is not over and there is no out punch yet.',
                    ],
                    'result' => 'The number cards at the top show how many people were present, and how many of them are labour, staff, on night shift or not in the employee list.',
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'Find people whose out punch is missing.',
                    'steps' => [
                        'Under Show, choose Missing out punch.',
                        'These people punched only once, or all their punches are within one hour, so their hours cannot be counted.',
                        'Waiting for ERP means the timekeeper\'s time has not arrived yet. It can take a few days, and the row fills itself when it does.',
                        'Missing means no time is expected any more. Ask the person or the foreman what happened that day.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'See the times that were entered by hand.',
                    'steps' => [
                        'Under Show, choose Entered by hand.',
                        'These times come from the timekeeper. The reason and the name are written under the hours.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'See which times came from the ERP.',
                    'steps' => [
                        'Under Show, choose Filled from ERP.',
                        'From ERP is written under the time that the timekeeper entered. The other time is the person\'s own punch.',
                        'This list has only the people with a missing punch. For people with both punches, choose Different out in ERP.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'Compare the last punch with the out in the ERP.',
                    'steps' => [
                        'Under Show, choose Different out in ERP.',
                        'These people have an out in the ERP that is more than one hour from their last punch.',
                        'The Out column shows the ERP time first, with From ERP under it. Their own time on the machine is written after Last punch.',
                        'The Hours column also shows both. The first number is with the ERP out, and the number after By punch is with the last punch.',
                        'The app counts the ERP out. If it looks wrong, ask the timekeeper to correct it in the ERP. The row follows on the next update.',
                    ],
                    'result' => 'The Different out in ERP card shows how many people this is on the chosen day.',
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'See the night shift.',
                    'steps' => [
                        'Under Show, choose Night shift.',
                        'A night counts on the day it started. Example: in at 18:00 on Monday and out at 05:00 on Tuesday is shown on Monday.',
                        'The app decides day or night from the person\'s punches of the last two weeks, so someone who changed shift a few days ago can still show the old one.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'See punch numbers that are not in the employee list.',
                    'steps' => [
                        'Under People, choose Not in the employee list.',
                        'These are often supplier workers. The Machine column shows where they punched.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'Give a punch number its supplier worker.',
                    'steps' => [
                        'Under People, choose Not in the employee list.',
                        'Click Add supplier worker under the punch number. The Supplier workers page opens with the number filled in.',
                        'Type the name and the supplier, then click Add worker.',
                    ],
                    'result' => 'The name and the supplier show on every day this number punched.',
                    'permission' => 'manpower.supplier-workers.add',
                ],
                [
                    'text' => 'See only the supplier workers of a day.',
                    'steps' => [
                        'Under People, choose Supplier workers. The supplier is written under each name.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
                [
                    'text' => 'Find one person.',
                    'steps' => [
                        'Type a name or employee number in the search box.',
                    ],
                    'permission' => 'attendance.daily.view',
                ],
            ],
        ],

        'manpower.supplier-workers' => [
            'title' => 'Supplier workers',
            'route' => '/manpower/supplier-workers',
            'intro' => 'The workers of labour suppliers, with the number they punch with. The app uses this list to show their names in Daily attendance. Open it with Attendance, then Supplier workers, in the left menu.',
            'actions' => [
                [
                    'text' => 'Find a supplier worker.',
                    'steps' => [
                        'Type a name, punch number or trade in the search box, or choose the supplier or the status.',
                        'Choose the project in the project list at the top of the app to see one project only.',
                    ],
                    'permission' => 'manpower.supplier-workers.view',
                ],
                [
                    'text' => 'Add one supplier worker.',
                    'steps' => [
                        'Click Add worker at the top.',
                        'Choose the project and type the punch number. This is the number the punch machine knows the worker by.',
                        'Type the name and the supplier. Pick the supplier from the list if it is there, or type a new one.',
                        'Type the trade if you know it, for example Carpenter.',
                        'Click Add worker.',
                    ],
                    'result' => 'The worker is in the list. Days this number already punched get the name too.',
                    'permission' => 'manpower.supplier-workers.add',
                ],
                [
                    'text' => 'Add many workers from Excel.',
                    'steps' => [
                        'Click Upload Excel at the top, then Download the empty file.',
                        'Fill one row for each worker: Punch number, Name, Supplier and Trade. Trade can stay empty. Save the file.',
                        'Choose the project, drop the file in the box and click Check file.',
                        'Read the numbers. Rows with a problem are listed with their row number and are not saved. Fix them in the file and choose it again, or go on without them.',
                        'Click Save workers.',
                    ],
                    'result' => 'New workers are added. A worker whose punch number is already in the list is updated, not added twice.',
                    'permission' => 'manpower.supplier-workers.import',
                ],
                [
                    'text' => 'Change a worker, or mark that a worker left.',
                    'steps' => [
                        'Find the worker with the search box, or choose the supplier.',
                        'Click the pencil at the end of the row and change what is wrong.',
                        'If the worker left, choose Left under Status.',
                        'Click Save.',
                    ],
                    'result' => 'Old attendance keeps the name of the worker.',
                    'permission' => 'manpower.supplier-workers.edit',
                ],
                [
                    'text' => 'Delete a worker added by mistake.',
                    'steps' => [
                        'Click the bin at the end of the row, then click Delete.',
                        'Do this only for a mistake. For someone who left, change the status to Left.',
                    ],
                    'result' => 'The punch number shows as Not in the employee list again.',
                    'permission' => 'manpower.supplier-workers.delete',
                ],
            ],
        ],

        'manpower.approvals' => [
            'title' => 'Team approvals',
            'route' => '/manpower/approvals',
            'intro' => 'For an engineer: the teams that foremen sent to you for a day. Check them, then approve them or send them back. Open it with Attendance, then Team approvals, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the team a foreman sent.',
                    'steps' => [
                        'Choose the day and the project at the top.',
                        'Click Open on the row of the foreman.',
                        'You see each worker with the work area, the category, the time in, the time out and the hours. Below is who sent or checked it, and when.',
                    ],
                    'permission' => 'manpower.approvals.view',
                ],
                [
                    'text' => 'Approve a foreman\'s team.',
                    'steps' => [
                        'Choose the project at the top, if you have more than one.',
                        'Choose the day in the Date box, or click a day after Waiting for you.',
                        'Click Open on the foreman\'s row. You see each worker with work area, category, in, out and hours.',
                        'If everything is right, click Approve.',
                    ],
                    'result' => 'The row shows Approved with your name. The foreman cannot change that day any more.',
                    'permission' => 'manpower.approvals.approve',
                ],
                [
                    'text' => 'Send a team back to the foreman.',
                    'steps' => [
                        'Open the foreman\'s row and click Send back.',
                        'Write what must be changed, then click Send back.',
                        'You can do the same with a day that is approved already.',
                    ],
                    'result' => 'The foreman gets an alert with your words, can change the day, and sends it to you again.',
                    'permission' => 'manpower.approvals.approve',
                ],
                [
                    'text' => 'See which foremen have not sent their day.',
                    'steps' => [
                        'Choose the day in the Date box.',
                        'A row with Not sent has a team, but the foreman has not sent it yet. Ask them to open My team and tap Send to engineer.',
                        'No punch counts the workers who are in the team but did not punch at the project.',
                    ],
                    'permission' => 'manpower.approvals.view',
                ],
                [
                    'text' => 'Understand why an approved day came back to you.',
                    'steps' => [
                        'When the timekeeper enters or takes back someone\'s times after your approval, the day waits for you again.',
                        'Click Open. Under History you see who did what, when and why.',
                        'A time the timekeeper entered shows Entered by hand, with the reason.',
                    ],
                    'permission' => 'manpower.approvals.view',
                ],
            ],
        ],
        'manpower.problems' => [
            'title' => 'Attendance issues',
            'route' => '/manpower/problems',
            'intro' => 'For a timekeeper: only the people whose day needs a look. Everyone else is left out. Open it with Attendance, then Attendance issues, in the left menu.',
            'actions' => [
                [
                    'text' => 'See whose day needs a look.',
                    'steps' => [
                        'Choose the project and the day at the top. The page opens on yesterday, because today is not over yet.',
                        'The lists show who has no out punch, who is in a team but has no punch, and who worked but is in no team.',
                        'Under Settled you see what was corrected already, with the reason and the name.',
                    ],
                    'permission' => 'manpower.issues.view',
                ],
                [
                    'text' => 'Enter the times of someone whose out punch is missing.',
                    'steps' => [
                        'Choose the project and the day at the top. The page opens on yesterday, because today is not over yet.',
                        'Find the person under Missing out punch and click Enter times.',
                        'Type the time in and the time out. If the out is earlier than the in, it counts for the next day.',
                        'Write the reason, then click Save.',
                    ],
                    'result' => 'The hours are counted, and Daily attendance shows Entered by hand. If the team was approved already, the engineer checks it again.',
                    'permission' => 'manpower.issues.add',
                ],
                [
                    'text' => 'Settle someone who was chosen by a foreman but has no punch.',
                    'steps' => [
                        'Find the person under In a team, but no punch.',
                        'If they worked, click Enter times, type the times and the reason, then click Save.',
                        'If they were not on site, click Was not here, write the reason, then click Save.',
                        'Punched at means that they punched at another project on that day, so their times cannot be entered here.',
                    ],
                    'permission' => 'manpower.issues.add',
                ],
                [
                    'text' => 'Settle someone who worked without a foreman.',
                    'steps' => [
                        'Find the person under Worked, but in no team.',
                        'If they belong to a foreman, ask that foreman to add them in My team. They leave this list by themselves.',
                        'If they need no foreman, click No foreman needed, write the reason, then click Save.',
                    ],
                    'permission' => 'manpower.issues.add',
                ],
                [
                    'text' => 'Take back a correction.',
                    'steps' => [
                        'Under Settled you see every correction of the day with the reason, the name and the time.',
                        'Click Take back on its row, then Take back again.',
                    ],
                    'result' => 'The problem is in the list again. The old correction stays on record.',
                    'permission' => 'manpower.issues.delete',
                ],
            ],
        ],

        'manpower.report' => [
            'title' => 'Daily manpower report',
            'route' => '/manpower/report',
            'intro' => 'How much labour worked at a project on a day, Pivot and suppliers apart, and who was absent. It is made from the punches and the foremen\'s teams by itself. Open it with Attendance, then Manpower report, in the left menu.',
            'actions' => [
                [
                    'text' => 'Read the report of a day.',
                    'steps' => [
                        'Choose the project and the day at the top. The page opens on yesterday, because today is not over yet.',
                        'The cards show how many people worked. Hours, below them, is the time of all of them together. No break is taken off.',
                        'Under By foreman, each row is one foreman, work area and category, with the number of people in each trade. The hours are written under the number.',
                        'In no team means that people punched but no foreman chose them.',
                        'Under By category you see each kind of work on its own.',
                        'By package shows only when work areas of the project are part of a package: the people of each package, added up from the work areas the foremen chose. No package (or in no team) is everybody else.',
                    ],
                    'result' => 'Teams tells you how many foremen\'s teams the engineer has approved. Until all are approved, the numbers can still change.',
                    'permission' => 'manpower.report.view',
                ],
                [
                    'text' => 'See the total of the month so far.',
                    'steps' => [
                        'Scroll down to Month so far.',
                        'Each row is one day. The last row adds up all days from the first of the month to the day you chose. It counts man-days: someone who worked ten days counts ten times.',
                    ],
                    'permission' => 'manpower.report.view',
                ],
                [
                    'text' => 'Get the report as Excel.',
                    'steps' => [
                        'Choose the project and the day, then click Excel.',
                        'The file has five sheets: Daily manpower, By category, Month so far, People and Absent.',
                    ],
                    'result' => 'The file is saved in the downloads of your computer.',
                    'permission' => 'manpower.report.export',
                ],
                [
                    'text' => 'See who was absent.',
                    'steps' => [
                        'Click Absent at the top.',
                        'The list has the labour of this project who have no punch anywhere on that day. People who worked at another project or are on leave are only counted.',
                        'If the timekeeper wrote a reason, it is in the last column.',
                    ],
                    'permission' => 'manpower.absent.view',
                ],
                [
                    'text' => 'Confirm the absent list.',
                    'steps' => [
                        'Click Absent at the top and check the names. If someone was on site, ask the timekeeper to enter their times first.',
                        'Click Confirm list, then Confirm.',
                    ],
                    'result' => 'Your name, the time and the list are saved. If the list changes later, the page shows who was added or removed, and Confirm list comes back.',
                    'permission' => 'manpower.absent.confirm',
                ],
            ],
        ],
        'manpower.timesheets' => [
            'title' => 'Supplier timesheets',
            'route' => '/manpower/timesheets',
            'intro' => 'The hours each labour supplier wrote for a month, next to the punches of the same workers. Only what differs needs a look. Open it with Attendance, then Timesheets, in the left menu.',
            'actions' => [
                [
                    'text' => 'See which suppliers agree with the punches.',
                    'steps' => [
                        'Choose the project and the month at the top. The page opens on last month.',
                        'Each row is one supplier who had workers here or sent a timesheet. Timesheet is what the supplier wrote, Punches is what the machines and the timekeeper say.',
                        'The last column shows how many workers differ.',
                    ],
                    'permission' => 'manpower.timesheets.view',
                ],
                [
                    'text' => 'Look at the differences of one supplier.',
                    'steps' => [
                        'Click Open on the row of the supplier.',
                        'Every worker with a difference is listed with the days. No punch: hours in the timesheet, but no punch here. Not in the timesheet: punched, but the supplier wrote no hours. Out punch missing: our hours are not known. More hours than the punches: over 30 minutes more than the time between in and out.',
                        'Click All workers to see also those who agree.',
                    ],
                    'permission' => 'manpower.timesheets.view',
                ],
                [
                    'text' => 'Upload the timesheet of a supplier.',
                    'steps' => [
                        'Click Upload timesheet and choose the supplier.',
                        'If you need the file to fill in, click Download the file to fill in. It has the workers of the supplier and one column for each day. Under each day goes the number of hours. Leave the box empty when someone did not work.',
                        'Drop the Excel file in the box, or click the box to choose it.',
                        'Click Check file. You see how many workers differ, or the rows that must be corrected first.',
                        'Click Save timesheet.',
                    ],
                    'result' => 'The supplier is in the list with the differences. A new timesheet for the same month takes the place of the old one.',
                    'permission' => 'manpower.timesheets.import',
                ],
                [
                    'text' => 'Settle a difference with a supplier.',
                    'steps' => [
                        'Click Open on the row of the supplier and find the worker.',
                        'If our side is wrong, correct it in Attendance issues. If the timesheet is wrong, ask the supplier for a new one and upload it. The difference then goes away by itself.',
                        'If the punches are right and nothing has to change, click Settle, write the reason, then click Save.',
                    ],
                    'result' => 'The worker is marked Settled with your name. The punches count, not the timesheet. If the hours change later, the difference is open again.',
                    'permission' => 'manpower.timesheets.settle',
                ],
            ],
        ],

        'manpower.month' => [
            'title' => 'Monthly record',
            'route' => '/manpower/month',
            'intro' => 'All labour of a project in a month, Pivot and suppliers apart. The head of the project confirms it, and only then the final report can be made. Open it with Attendance, then Monthly record, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the man-days of a month and what is still open.',
                    'steps' => [
                        'Choose the project and the month at the top. The page opens on last month.',
                        'The cards count man-days: someone who worked ten days counts ten times.',
                        'Still open lists what someone has to look at before the month is confirmed, for example teams that are not approved.',
                        'Under Suppliers and Day by day you see the same numbers in detail.',
                    ],
                    'permission' => 'manpower.month.view',
                ],
                [
                    'text' => 'Get the final report as Excel.',
                    'steps' => [
                        'Choose the project and the month. Final report works only after the month is confirmed.',
                        'Click Final report.',
                        'The file has five sheets: Month, Suppliers, Pivot labour, Supplier labour and Differences.',
                    ],
                    'result' => 'The file is saved in the downloads of your computer. It always shows the numbers that were confirmed.',
                    'permission' => 'manpower.month.export',
                ],
                [
                    'text' => 'Confirm a month.',
                    'steps' => [
                        'Wait until the month is over, then choose it at the top.',
                        'Read Still open. Differences with suppliers must be settled first: click Attendance, then Timesheets, in the left menu.',
                        'Click Confirm month. If anything else is still open, write why the month can be confirmed anyway.',
                        'Click Confirm.',
                    ],
                    'result' => 'Your name and the time are saved, and the month is closed: nobody can change its teams, corrections or timesheets.',
                    'permission' => 'manpower.month.confirm',
                ],
                [
                    'text' => 'Open a confirmed month again.',
                    'steps' => [
                        'Choose the month and click Open again.',
                        'Write the reason, then click Open again.',
                    ],
                    'result' => 'The month can be changed, and must be confirmed again. The old confirmation stays on record.',
                    'permission' => 'manpower.month.reopen',
                ],
            ],
        ],

        'manpower.team' => [
            'title' => 'My team',
            'route' => '/manpower/team',
            'intro' => 'For a foreman: the workers who work with you on a day, with their work area and category. The list shows the workers who punched at your project. Open it with Attendance, then My team, in the menu.',
            'actions' => [
                [
                    'text' => 'See who is in your team and who is on site.',
                    'steps' => [
                        'Choose the project and the day at the top.',
                        'My team shows the workers you chose, with the time they came in, their work area and category.',
                        'Click Workers on site to see everyone else who punched there.',
                    ],
                    'permission' => 'manpower.team.view',
                ],
                [
                    'text' => 'Choose your workers for today.',
                    'steps' => [
                        'Choose your project at the top, if you have more than one.',
                        'Open Workers on site. It shows everyone who punched at the project and is not in your team.',
                        'Tap each worker who works with you. Type a name, number or trade in the search box to find someone.',
                        'Tap Add to my team at the bottom.',
                        'Choose the work area and the category, then tap Save.',
                    ],
                    'result' => 'The workers are now under My team.',
                    'permission' => 'manpower.team.edit',
                ],
                [
                    'text' => 'Choose your workers for more than one day.',
                    'steps' => [
                        'Choose the workers and tap Add to my team.',
                        'In Until, choose the last day. You can choose up to 31 days.',
                        'Tap Save.',
                    ],
                    'result' => 'Each day opens with the same team. A worker who did not punch shows No punch here.',
                    'permission' => 'manpower.team.edit',
                ],
                [
                    'text' => 'Send your team to the engineer.',
                    'steps' => [
                        'When everyone is in your team, tap Send to engineer.',
                        'Tap Send. After that you cannot change this day.',
                        'The line above the list shows With the engineer, Approved, or Sent back.',
                    ],
                    'result' => 'The engineer sees your team and approves it or sends it back.',
                    'permission' => 'manpower.team.send',
                ],
                [
                    'text' => 'Correct a day that was sent back.',
                    'steps' => [
                        'An alert tells you when the engineer sends a day back. You also see Sent back at the top of My team; tap the day to open it.',
                        'Read what the engineer wrote, change your team, then tap Send to engineer again.',
                    ],
                    'permission' => 'manpower.team.edit',
                ],
                [
                    'text' => 'Choose the right category.',
                    'steps' => [
                        'Direct Labor: work that is measured, for example block work.',
                        'Indirect Labor: support work, for example cleaning, flagmen and watchmen.',
                        'Rework: doing finished work again, or repairing it.',
                        'Missed Items: work that was left out of the budget.',
                        'Work on Behalf of Others: work done for another company.',
                    ],
                    'permission' => 'manpower.team.edit',
                ],
                [
                    'text' => 'Change the work area or category of someone in your team.',
                    'steps' => [
                        'Under My team, tap the workers.',
                        'Tap Change at the bottom, choose the new work area or category, then tap Save.',
                    ],
                    'permission' => 'manpower.team.edit',
                ],
                [
                    'text' => 'Take someone out of your team.',
                    'steps' => [
                        'Under My team, tap the workers, then tap Remove at the bottom.',
                        'Choose This day only, or This day and later days, then tap Remove.',
                    ],
                    'result' => 'Another foreman can choose them now.',
                    'permission' => 'manpower.team.edit',
                ],
                [
                    'text' => 'Understand why you cannot choose someone.',
                    'steps' => [
                        'A worker with a foreman\'s name under them is in that foreman\'s team on this day. Ask that foreman to remove them first.',
                        'A worker who is not in the list has not punched at this project on this day, or the app has not read the punch yet.',
                        'Only today and yesterday can be changed, and only until you send the day to the engineer. A day that was sent back can always be changed.',
                    ],
                    'permission' => 'manpower.team.view',
                ],
            ],
        ],

        'manpower.zones' => [
            'title' => 'Work areas',
            'route' => '/manpower/zones',
            'intro' => 'The work areas of each project: the places on site where the foremen\'s teams work, such as Basement 2 or Podium. The foreman chooses one for the team each day, and the Daily Manpower Report counts by them. Open it with Attendance, then Work areas, in the left menu. The same list is on Project setup (Projects, in the left menu).',
            'actions' => [
                [
                    'text' => 'Add a work area.',
                    'steps' => [
                        'Click Add work area at the top.',
                        'Choose the project and type the name of the work area, as the site calls it.',
                        'When the project has packages or towers: under Tower, choose the tower the area is in. The package of that tower fills in by itself. For an area outside the towers, choose the package under Package. Both can stay empty.',
                        'Click Add work area.',
                    ],
                    'result' => 'The foremen of the project can choose the new work area on My team from now on.',
                    'permission' => 'manpower.zones.add',
                ],
                [
                    'text' => 'Rename a work area, change its package or tower, or stop using it.',
                    'steps' => [
                        'Click the pencil at the end of the row.',
                        'Change the name, the tower or the package, or choose Not in use under Status when the work there is finished.',
                        'Click Save.',
                    ],
                    'result' => 'The Daily Manpower Report adds up the labour by package from the package of each work area.',
                    'permission' => 'manpower.zones.edit',
                ],
                [
                    'text' => 'Delete a work area added by mistake.',
                    'steps' => [
                        'Click the bin at the end of the row, then click Delete.',
                    ],
                    'permission' => 'manpower.zones.delete',
                ],
                [
                    'text' => 'See the work areas of one project.',
                    'steps' => [
                        'Choose the project in the project list at the top of the app.',
                        'Package and Tower show what each work area is part of. A dash means it is an area of the whole project.',
                    ],
                    'permission' => 'manpower.zones.view',
                ],
            ],
        ],

        'attendance.other-site' => [
            'title' => 'At another site',
            'route' => '/attendance/other-site',
            'intro' => 'Workers who punch at another site than their current project. It is only a list: transfers are approved on the Transfer requests page. Open it with Attendance, then At another site, in the left menu.',
            'actions' => [
                [
                    'text' => 'Understand the numbers at the top.',
                    'steps' => [
                        'The first number is how many workers last punched at a project that is not their own. Example: the app says P172C, but they punched on a machine at P155.',
                        'The second number is the part of them who did this for several days in a row. Only these get a transfer request.',
                        'The last line says when the app last read the punch machines. Later punches are not counted yet.',
                    ],
                    'permission' => 'attendance.other-site.view',
                ],
                [
                    'text' => 'See who is working at another site.',
                    'steps' => [
                        'Each row shows the worker, their current project, and where they punched.',
                        'Days in a row is how many working days they punched only at that site.',
                        'Under Away for, choose 1 day or more to also see one-day visits, or more days to see only long stays.',
                        'Type a name or employee number in the search box to find one person.',
                    ],
                    'permission' => 'attendance.other-site.view',
                ],
                [
                    'text' => 'See one project only.',
                    'steps' => [
                        'Choose the project in the project list at the top of the app.',
                        'You now see its own workers who are away, and workers of other projects who punch there.',
                    ],
                    'permission' => 'attendance.other-site.view',
                ],
                [
                    'text' => 'Download the list as an Excel file.',
                    'steps' => [
                        'Set the filters you want first.',
                        'Click Download Excel at the top right.',
                    ],
                    'result' => 'An Excel file downloads with every worker that matches, not only the page on screen.',
                    'permission' => 'attendance.other-site.export',
                ],
            ],
        ],

        'attendance.transfers' => [
            'title' => 'Transfer requests',
            'route' => '/attendance/transfers',
            'intro' => 'Workers of other projects who have been punching at your site. Nobody is moved until you press OK. Open it with Attendance, then Transfer requests, in the left menu, or from the bell at the top.',
            'actions' => [
                [
                    'text' => 'See who is waiting to be moved to your site.',
                    'steps' => [
                        'Stay on the Waiting for OK tab. Each row shows the worker, their current project, and where they punch.',
                    ],
                    'permission' => 'attendance.transfer-requests.view',
                ],
                [
                    'text' => 'Move a worker to your project.',
                    'steps' => [
                        'Stay on the Waiting for OK tab. Each row shows the worker, their current project, and where they punch.',
                        'Click OK on the row.',
                        'If several projects use that punch device, choose the right one under New project.',
                        'Click Transfer.',
                    ],
                    'result' => 'The worker is on the new project from today, and the transfer shows in their Project assignments.',
                    'permission' => 'attendance.transfer-requests.approve',
                ],
                [
                    'text' => 'Say no when the worker should stay on their current project.',
                    'steps' => [
                        'Click Reject on the row.',
                        'Write a reason if you like.',
                        'Click Reject request.',
                    ],
                    'result' => 'Nothing changes for the worker. You are not asked again while they stay at that site.',
                    'permission' => 'attendance.transfer-requests.approve',
                ],
                [
                    'text' => 'See what was decided before, and by whom.',
                    'steps' => [
                        'Click the Decided tab.',
                        'Type a name or employee number in the search box to find one person.',
                    ],
                    'permission' => 'attendance.transfer-requests.view',
                ],
                [
                    'text' => 'See who still has the old project in the ERP.',
                    'steps' => [
                        'Click the ERP update pending tab.',
                        'Ask the ERP team to change the project of each worker to the one under New project.',
                    ],
                    'result' => 'A worker leaves this list by itself after the ERP is changed and synced. Until then they stay on the new project here.',
                    'permission' => 'attendance.transfer-requests.view',
                ],
            ],
        ],

        'import' => [
            'title' => 'Import HR list',
            'route' => '/import',
            'intro' => 'Brings an employee list in Excel into the system. The file can have any layout. Nothing is saved until you click Start import. Open it with Tools, then Import, in the left menu.',
            'actions' => [
                [
                    'text' => 'Upload an Excel file in any layout.',
                    'steps' => [
                        'Drop the .xlsx file on the upload box, or click the box and choose the file.',
                        'Wait while the system reads every row. Large files take a few minutes.',
                        'Check Sheet and "Headings are on". If they are wrong, choose the right sheet and the row that has the column names. Choose "No headings in this sheet" if there are none.',
                        'Cells with a formula are read as the value you see in Excel. #N/A counts as empty.',
                    ],
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
                [
                    'text' => 'Match the columns.',
                    'steps' => [
                        'Under Column mapping, each box is something the system can save. It shows the column of your file it was matched to.',
                        'Click a box to choose another column, or "Not in this file".',
                        'Employee number is always needed. New employees also need a name, a contract type and a project. Employees already in the system can be updated with fewer columns.',
                        'Click Re-check.',
                    ],
                    'result' => 'After you start the import, the next file with the same headings is matched the same way by itself.',
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
                [
                    'text' => 'Say what unknown values mean.',
                    'steps' => [
                        'Look at "Values the system does not know". It lists projects, positions, departments, nationalities and other values that are not in the system.',
                        'Click Change next to a value and choose what it means, or choose "Leave empty".',
                        'Click Re-check when you are done.',
                    ],
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
                [
                    'text' => 'Review new, changed and wrong rows.',
                    'steps' => [
                        'The boxes at the top show how many rows are valid, have problems, are new employees and are updates.',
                        'Problems lists rows that will be skipped.',
                        'Values left out lists employees who are imported without one value, for example a passport number that is not a number.',
                        'Click Continue when it looks right, or "Choose another file" to start again. Continue stays grey while no row is valid, or until you click Re-check after a change.',
                    ],
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
                [
                    'text' => 'Run the import.',
                    'steps' => [
                        'On the Ready to import screen, tick whether to create the new projects, positions and departments.',
                        'Click Start import and wait for the progress bar to finish.',
                        'Click "Download error report" to get the rows that failed and the values that were left out as Excel. Fix them and import the file again (that is safe). ID numbers are not repeated in the report.',
                        'Earlier imports are listed under Recent imports.',
                    ],
                    'result' => 'New employees are added and existing ones are updated, with their ID documents and emergency contact. A changed project is recorded as a transfer.',
                    'permission' => 'employees.list.import',
                    'company_wide' => true,
                ],
            ],
        ],

        'inductions' => [
            'title' => 'Induction register',
            'route' => '/inductions',
            'intro' => 'Who has done the site induction, and who is due a refresher. Open it with Records, then Inductions, in the left menu.',
            'actions' => [
                [
                    'text' => 'See who is in date and who is due.',
                    'steps' => [
                        'Click a status at the top: Valid, Due soon, Overdue or Missing.',
                        'Under the status buttons, type in Employee no or Name to find one worker.',
                        'Use the Position and Project boxes to see only those workers. You can pick more than one position.',
                        'Click Clear filters to see everyone again.',
                        'Each row shows the last induction date and when the next refresher is due.',
                    ],
                    'permission' => 'safety.inductions.view',
                ],
                [
                    'text' => 'Record an induction session for many workers at once.',
                    'steps' => [
                        'Tick the box next to each worker who attended. The box in the heading ticks the whole page.',
                        'Click Record attendance at the top right.',
                        'Choose the project, the induction type and the date (today or earlier). The next refresher date shows under the date. Add who conducted it if you like.',
                        'Click "Record for" (it shows how many workers).',
                    ],
                    'result' => 'Each worker gets the induction and their next refresher date is worked out for you.',
                    'permission' => 'safety.inductions.add',
                ],
            ],
        ],

        'certificates' => [
            'title' => 'Certificates',
            'route' => '/certificates',
            'intro' => 'Training certificates of your workers and when they expire. Open it with Records, then Certificates, in the left menu.',
            'actions' => [
                [
                    'text' => 'Find certificates that are expiring or expired.',
                    'steps' => [
                        'Click a status at the top, for example Due soon or Overdue.',
                        'Use the Certificate type box to see one kind only.',
                        'Type a name or employee number in the search box to find one worker.',
                    ],
                    'permission' => 'safety.certificates.view',
                ],
                [
                    'text' => 'Add or renew a certificate.',
                    'steps' => [
                        'Open the worker\'s profile (click their name).',
                        'Open the Induction & training section and click Add certificate.',
                        'Choose the certificate, type the dates, drop the scan in the upload box, and click Save.',
                    ],
                    'permission' => 'safety.certificates.add',
                ],
            ],
        ],

        'incidents' => [
            'title' => 'Incidents',
            'route' => '/incidents',
            'intro' => 'Accidents, near misses and other site incidents. Open it with Records, then Incidents, in the left menu.',
            'actions' => [
                [
                    'text' => 'Find and read an incident.',
                    'steps' => [
                        'Use the Incident type box and the From and To dates to narrow the list.',
                        'Or type a report number, a word from the description, or a worker\'s name in the search box.',
                        'Click the report number to open the incident.',
                    ],
                    'permission' => 'safety.incidents.view',
                ],
                [
                    'text' => 'Report a new incident.',
                    'steps' => [
                        'Click Report incident at the top right.',
                        'Choose the project, the incident type and the date and time (not in the future), and describe what happened.',
                        'Under Workers involved, type at least 2 letters of a name and pick the worker. Set their injury and lost days.',
                        'Leave Report no empty to number it automatically, and click Save incident.',
                    ],
                    'permission' => 'safety.incidents.add',
                ],
                [
                    'text' => 'Change an incident.',
                    'steps' => [
                        'Open the incident from the list.',
                        'Change what you need and click Save changes.',
                    ],
                    'permission' => 'safety.incidents.edit',
                ],
                [
                    'text' => 'Delete an incident.',
                    'steps' => [
                        'Open the incident from the list.',
                        'Click Delete at the top right and confirm.',
                    ],
                    'permission' => 'safety.incidents.delete',
                ],
            ],
        ],

        'qr' => [
            'title' => 'QR & stickers',
            'route' => '/qr-stickers',
            'intro' => 'Helmet QR tags and the sticker sheets you print for them. Open it with Tools, then QR & Stickers, in the left menu.',
            'actions' => [
                [
                    'text' => 'See who needs a tag or a sticker.',
                    'steps' => [
                        'Click a Tag state at the top: No tag, Not printed or Printed.',
                        'If a bar says some tags are not printed yet, click Show them.',
                    ],
                    'permission' => 'qr.tags.view',
                ],
                [
                    'text' => 'Find a worker.',
                    'steps' => [
                        'Type a name, employee number or tag code in the search box.',
                        'Tick "Include workers who left" to see them too.',
                    ],
                    'permission' => 'qr.tags.view',
                ],
                [
                    'text' => 'Choose whose stickers to print.',
                    'steps' => [
                        'Tick the box next to each worker. The box in the heading ticks the whole page.',
                        'Or click "Select all" above the list to tick every matching worker (up to 180 at a time).',
                        'The line above the list shows how many are ticked and how many A4 sheets that makes (18 stickers per sheet).',
                    ],
                    'permission' => 'qr.tags.print',
                ],
                [
                    'text' => 'Print the sticker sheet.',
                    'steps' => [
                        'Click Preview sheet to check it on screen.',
                        'Click Download PDF and print the file on A4 sticker paper.',
                    ],
                    'result' => 'Those tags are marked as printed.',
                    'permission' => 'qr.tags.print',
                ],
                [
                    'text' => 'Issue or replace a tag.',
                    'steps' => [
                        'Worker with no tag: click the three dots on their row, then Issue tag.',
                        'Helmet lost: click the three dots on the row, then "New code (helmet lost)".',
                    ],
                    'permission' => 'qr.tags.add',
                ],
                [
                    'text' => 'Revoke a tag.',
                    'steps' => [
                        'Click the three dots on the worker\'s row, then Revoke tag.',
                    ],
                    'result' => 'Scanning that sticker no longer works.',
                    'permission' => 'qr.tags.delete',
                ],
            ],
        ],

        'scan' => [
            'title' => 'Scan helmet',
            'route' => '/scan',
            'intro' => 'Scan a worker\'s helmet QR tag with your phone camera to see their emergency card.',
            'actions' => [
                [
                    'text' => 'Scan a helmet.',
                    'steps' => [
                        'Click Tools in the left menu, then Scan helmet. Allow the camera if your phone asks.',
                        'Point the camera at the QR sticker on the helmet and hold still.',
                        'If the camera does not work, type the tag code under "Or type the tag code" and click Open.',
                    ],
                    'result' => 'The emergency card opens: blood group, medical alert, who to call (tap to call), induction and certificates.',
                    'permission' => 'qr.tags.scan',
                ],
            ],
        ],

        'medical' => [
            'title' => 'Medical worklist',
            'route' => '/medical',
            'intro' => 'Workers who are waiting for a medical screening. Open it with Records, then Medical, in the left menu.',
            'actions' => [
                [
                    'text' => 'See who is waiting for a screening.',
                    'steps' => [
                        'At the top, click Pre-employment (new joiners) or Post-induction (after their induction).',
                        'Under those two buttons, type in Employee no or Name to find one worker.',
                        'Use the Position and Project boxes to see only those workers. You can pick more than one position.',
                        'Click Clear filters to see everyone again.',
                    ],
                    'permission' => 'medical.screenings.view',
                ],
                [
                    'text' => 'Record a screening.',
                    'steps' => [
                        'Click Record on the worker\'s row.',
                        'Type the date, choose the result, and add observations if needed.',
                        'Click Save.',
                    ],
                    'result' => 'The worker leaves the worklist.',
                    'permission' => 'medical.screenings.add',
                ],
            ],
        ],

        'reports' => [
            'title' => 'Reports',
            'route' => '/reports',
            'intro' => 'Excel downloads for your projects. Open it with Tools, then Reports, in the left menu. Every download is recorded.',
            'actions' => [
                [
                    'text' => 'Download the employee list.',
                    'steps' => [
                        'Set the filters at the top if you want only some employees (leave a filter empty for all).',
                        'On the Employee list card, click Download Excel.',
                    ],
                    'result' => 'The Excel file is saved to your Downloads folder.',
                    'permission' => 'employees.list.export',
                ],
                [
                    'text' => 'Download the compliance report.',
                    'steps' => [
                        'Set the filters at the top if you need to.',
                        'On the Compliance report card, click Download Excel.',
                    ],
                    'result' => 'The Excel file is saved to your Downloads folder.',
                    'permission' => 'safety.compliance.export',
                ],
            ],
        ],

        'admin.users' => [
            'title' => 'Users',
            'route' => '/admin/users',
            'intro' => 'Who can sign in, and what they can do on which projects. Open it with Admin, then Users, in the left menu.',
            'actions' => [
                [
                    'text' => 'See who has an account, and with which roles.',
                    'steps' => [
                        'Search a name or email, or choose a status, role or project.',
                        'Click a user to see each role with its project and dates, and the last sign-in.',
                    ],
                    'permission' => 'admin.users.view',
                ],
                [
                    'text' => 'Add a user.',
                    'steps' => [
                        'Click Add user at the top right.',
                        'Type their Employee ID. The app finds the employee, shows who it is, and fills in Full name and Designation for you. You can still change both.',
                        'If they are not in the employee list, leave Employee ID empty and type the Full name and Designation yourself.',
                        'Type their Work email. They sign in with it. Then click Create user.',
                        'Copy the one-time password that appears and send it to them privately.',
                    ],
                    'result' => 'They must choose a new password the first time they sign in.',
                    'permission' => 'admin.users.add',
                ],
                [
                    'text' => 'Correct a user\'s name, email or designation.',
                    'steps' => [
                        'Click the user in the list.',
                        'Under Profile, change the Full name, Work email or Designation.',
                        'Click Save.',
                    ],
                    'permission' => 'admin.users.edit',
                ],
                [
                    'text' => 'Give a user a role, or take it away.',
                    'steps' => [
                        'Click the user in the list.',
                        'Click Grant role, choose the role, and choose All projects or One project.',
                        'Set the Starts and Ends dates if it is only for a while. The end date must be today or later, and not before the start date. Click Grant role.',
                        'To change the dates or remove a role, use the icons on its row.',
                    ],
                    'permission' => 'admin.users.assign',
                ],
                [
                    'text' => 'Block a user, or let them in again.',
                    'steps' => [
                        'Click the user in the list and find Sign-in & security.',
                        'Click Deactivate, then confirm. Reactivate lets them in again.',
                    ],
                    'result' => 'A blocked user is signed out at once. Their roles are kept.',
                    'permission' => 'admin.users.status',
                ],
                [
                    'text' => 'Give a user a new password.',
                    'steps' => [
                        'Click the user in the list and find Sign-in & security.',
                        'Click Reset, then Reset password.',
                        'Copy the one-time password that appears and send it to them privately.',
                    ],
                    'result' => 'They are signed out everywhere and must choose a new password at the next sign-in.',
                    'permission' => 'admin.users.reset-password',
                ],
                [
                    'text' => 'Unlock a user.',
                    'steps' => [
                        'Click the user in the list and find Sign-in & security.',
                        'Click Unlock. It is there only when they typed a wrong password too many times.',
                    ],
                    'permission' => 'admin.users.unlock',
                ],
            ],
        ],

        'admin.roles' => [
            'title' => 'Roles',
            'route' => '/admin/roles',
            'intro' => 'A role is a named set of permissions that you give to users. Open it with Admin, then Roles, in the left menu.',
            'actions' => [
                [
                    'text' => 'Check what a role may do.',
                    'steps' => [
                        'Click the role in the list. It opens on the Permissions tab, with one card for each module. Click a card to open it; the ticked boxes are the permissions of the role.',
                        'The box "What this role can do" on the left says the same in plain words. Click a name under Modules to jump to that module.',
                        'To see only what the role has, click Granted next to the search box. Click All to see everything again.',
                        'Click "View as role" to see the menu and actions a user with it would get.',
                        'Click the Change history tab to see who changed the role, when and why.',
                        'Click the Assigned users tab to see who has the role. This tab is there only if you may also open the Users page.',
                    ],
                    'permission' => 'admin.roles.view',
                ],
                [
                    'text' => 'Create a role.',
                    'steps' => [
                        'Click New role. To start from a copy, click the three dots on a role and choose Clone.',
                        'On the Details tab, type the role name and a short description.',
                        'Click the Permissions tab and tick what the role should have. Use the search box to find a permission.',
                        'Each card is one module. Each row is one part of the app and each column is what the user may do there, such as View, Add or Delete. View is ticked for you when another box needs it.',
                        'To set a whole module at once, click No access, View only or Full at the top of its card.',
                        'To start from a ready set, click Apply preset and choose "View only, every module", Full access, or a role under "Copy from a role".',
                        'If a yellow note says a page also needs another permission, click "Tick it".',
                        'Click Create role in the dark bar at the bottom.',
                    ],
                    'permission' => 'admin.roles.add',
                ],
                [
                    'text' => 'Change a role, or pause it.',
                    'steps' => [
                        'Click the role in the list, or click the three dots on it and choose Edit.',
                        'Tick or untick boxes on the Permissions tab, or change the name, description or colour on the Details tab. A row you changed turns blue with "Added" or red with "Removed". Nothing is saved yet.',
                        'A dark bar at the bottom counts your unsaved changes. Click Discard to undo them all, or click "Review & save".',
                        'A popup lists every change and says how many users it reaches. You can type a reason under "Reason for change"; it is kept in the audit log and in the Change history tab.',
                        'Click the Save button of the popup. It shows the number of changes, such as "Save 2 changes". "Back to editing" closes the popup without saving.',
                        'To pause a role, click the three dots on the Roles list and choose Deactivate. Nobody gets anything from it until you choose Activate.',
                    ],
                    'result' => 'Users with this role get the change at once.',
                    'permission' => 'admin.roles.edit',
                ],
                [
                    'text' => 'Bring back a deleted role.',
                    'steps' => [
                        'On the Roles list, click New role.',
                        'Type the exact name of the deleted role and click Create role.',
                        'A blue box says that a role with this name was deleted. Click Restore deleted role.',
                    ],
                    'result' => 'The role is back on the Roles list with the permissions it had. Nobody has it until it is granted again on the Users page.',
                    'permission' => 'admin.roles.add',
                ],
                [
                    'text' => 'Delete a role.',
                    'steps' => [
                        'On the Roles list, click the three dots on the role and choose Delete, then confirm.',
                        'Or open the role, click the three dots at the top right, choose Delete role, then confirm.',
                        'A role that users still have cannot be deleted.',
                    ],
                    'permission' => 'admin.roles.delete',
                ],
            ],
        ],

        'ppe.issue' => [
            'title' => 'Issue PPE',
            'route' => '/ppe/issue',
            'intro' => 'Give PPE to one worker or to many workers at once, and see what they already have. Open it with PPE, then Issue PPE, in the left menu.',
            'actions' => [
                [
                    'text' => 'Give PPE to one or many workers.',
                    'steps' => [
                        'The page has three steps, shown across the top: Workers, Items, and Reason and save. In Workers, find the workers with the filters Employee no, Name, Employee type, Position and Project. The project you chose in the top bar is already set.',
                        'Tick the box in front of each worker. To tick everyone who matches the filters, on all pages, click Select all. Your ticks stay when you change a filter or the page. To start again, click Clear selection. Then click Next.',
                        'In Items, tick each item you want to give. To find an item, type in Search item, code, colour or size, or choose in Which items to show: All items, Only items I ticked, or Only items they need (expired, due soon or never given).',
                        'Choose the Colour / size of each item and set the quantity with the minus and plus buttons. The item code is in brackets. If you ticked several workers, the box is called Size for everyone. To give one item in two colours or sizes, click Another colour / size under it.',
                        'If the workers need different sizes, click Set size per worker under the item. A list of the workers opens. The Status of each worker shows if their last one is still valid, in how many days it expires, or how long ago it expired. The size each worker got last time is already chosen, and workers without a size come first. Choose or change the sizes and quantities. To give the rest one size, choose it in Size for everyone and click Fill empty sizes with. To close the list, click Same size for everyone.',
                        'Click Next. If a worker still has no size, you see their name.',
                        'In Reason and save, check the list of items, choose the Reason and check the Issued on date. If the workers pay, type the Deduction amount (AED), which each worker pays, or leave it empty for the usual amount. To change something, click Back.',
                        'Click Save for. The button shows how many employees get PPE. If some workers still have a valid item, you see their names. Choose Skip these items for them, or Give anyway, and click Save for again. Employees who get nothing are not counted.',
                    ],
                    'result' => 'A green message says "PPE saved for" and the worker\'s name or the number of workers, and the list PPE just issued opens. If it did not save, a red message starts with "Not saved" and says why. What you ticked stays, so you can fix it and click Save for again.',
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'See what you just gave to whom.',
                    'steps' => [
                        'After you save, the list PPE just issued opens. It has one line per item: the worker, the item with its colour, the size, the quantity and the date it is valid until.',
                        'If some workers were skipped, the list Not given, still valid is below it, with their names and items.',
                        'Click Issue more PPE to start again with the Workers step.',
                    ],
                    'result' => 'The list closes when you leave the page. The PPE register always keeps every item given.',
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'Download what you just gave as Excel.',
                    'steps' => [
                        'Save the PPE. The list PPE just issued opens.',
                        'Click Export to Excel. The file has the same columns as the PPE register.',
                    ],
                    'result' => 'Your browser downloads an Excel file whose name starts with "ppe-issued".',
                    'permission' => 'ppe.given.export',
                ],
                [
                    'text' => 'Check what PPE workers have.',
                    'steps' => [
                        'In the Workers step, tick one worker. PPE issued, below the list, shows everything they were given before.',
                        'Click Next and read the What they have column: Valid until, Due soon, Expired or Never given, with the date and colour / size last given.',
                        'If you ticked several workers, the column shows how many of them have the item valid, due soon or expired, and how many were never given it.',
                    ],
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'Give PPE to one worker with a standard kit, or record PPE transferred from another project.',
                    'steps' => [
                        'In the Workers step, tick only that worker, then click Issue PPE next to PPE issued, below the list.',
                        'Choose the issue type, the date and the Reason. If the worker pays, type the Deduction amount (AED) or leave it empty for the usual amount.',
                        'To fill the items in one go, choose a kit in Standard kit. Its items appear below: change or remove any of them.',
                        'Choose each item, its Colour / size and the quantity. Click Add item for more lines.',
                        'Click Save. If an item is still valid, tick Give anyway and click Save again only if the worker really needs a new one.',
                    ],
                    'result' => 'The record appears under PPE issued. In the Items step, the items you gave show their new Valid until date.',
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'Change a PPE record.',
                    'steps' => [
                        'In the Workers step, tick only that worker.',
                        'Under PPE issued, below the list, click the pencil icon on the row.',
                        'Change what is wrong and click Save.',
                    ],
                    'permission' => 'ppe.given.edit',
                ],
                [
                    'text' => 'Delete a PPE record.',
                    'steps' => [
                        'In the Workers step, tick only that worker.',
                        'Under PPE issued, below the list, click the bin icon on the row.',
                        'Click Delete to confirm.',
                    ],
                    'permission' => 'ppe.given.delete',
                ],
            ],
        ],

        'ppe.subcontractors' => [
            'title' => 'Subcontractor PPE',
            'route' => '/ppe/subcontractors',
            'intro' => 'PPE given to subcontractor workers, who are not in the employee list. It counts in the project\'s stock and the PPE register, but has no expiry alerts. Open it with PPE, then Subcontractor PPE, in the left menu.',
            'actions' => [
                [
                    'text' => 'See PPE given to subcontractor workers.',
                    'steps' => [
                        'To see one project only, click the "All my projects" box in the top bar and choose the project.',
                        'Type a company, a worker\'s name or an ID in the "Search company, name or ID" box.',
                    ],
                    'permission' => 'ppe.subcontractors.view',
                ],
                [
                    'text' => 'Give PPE to a subcontractor worker.',
                    'steps' => [
                        'Click Give PPE at the top right.',
                        'Choose the Project. Type the Company: pick it from the list, or type a new name to add it.',
                        'Type the Worker name and the ID / tally no.',
                        'Check the Date and the Reason ("Issued to subcontractor" is chosen for you). If the subcontractor is charged for it, type the Deduction amount (AED) or leave it empty for the usual amount.',
                        'To fill the items in one go, choose a kit in Standard kit. Its items appear below: change or remove any of them.',
                        'Choose each Item, its Colour / size and the Qty. Click Add item for more lines.',
                        'Click Save.',
                    ],
                    'result' => 'The PPE appears in the list, in the PPE register and in the project\'s stock.',
                    'permission' => 'ppe.subcontractors.add',
                ],
                [
                    'text' => 'Change subcontractor PPE.',
                    'steps' => [
                        'In the list, click the pencil icon on the row.',
                        'Change what is wrong and click Save.',
                    ],
                    'permission' => 'ppe.subcontractors.edit',
                ],
                [
                    'text' => 'Delete subcontractor PPE.',
                    'steps' => [
                        'In the list, click the bin icon on the row.',
                        'Click Delete to confirm.',
                    ],
                    'permission' => 'ppe.subcontractors.delete',
                ],
            ],
        ],

        'ppe.expiring' => [
            'title' => 'Expiring PPE',
            'route' => '/ppe/expiring',
            'intro' => 'PPE your workers hold that has expired or will expire soon, the latest given first, so the site can plan new issues. Workers are shown under the project they work on now. Open it with PPE, then Expiring PPE, in the left menu.',
            'actions' => [
                [
                    'text' => 'See whose PPE is expired or due soon.',
                    'steps' => [
                        'To see one project only, click the "All my projects" box in the top bar and choose the project.',
                        'In Expires within, choose how many days ahead to look (expired PPE is always shown).',
                        'In Show, choose Expired only or Due soon only to see one group.',
                        'Choose an Item to see one kind of PPE, or type a worker\'s name or employee number in the "Search name or employee no" box.',
                        'Click Clear filters to see everything again.',
                    ],
                    'result' => 'The number cards at the top show how many items have expired and how many are due soon.',
                    'permission' => 'ppe.reports.view',
                ],
                [
                    'text' => 'Give new PPE to a worker on the list.',
                    'steps' => [
                        'Click Give PPE at the end of the worker\'s row.',
                        'The Issue PPE page opens with the worker already chosen. Give the PPE there as usual.',
                    ],
                    'result' => 'Once given, the worker drops off this list.',
                    'permission' => 'ppe.given.add',
                ],
                [
                    'text' => 'Download the list as Excel.',
                    'steps' => [
                        'Set the filters you want.',
                        'Click Download Excel at the top right.',
                    ],
                    'result' => 'You get an Excel file with the rows that match your filters.',
                    'permission' => 'ppe.reports.export',
                ],
            ],
        ],

        'ppe.register' => [
            'title' => 'PPE register',
            'route' => '/ppe/register',
            'intro' => 'Every PPE item given to workers, newest first, like the site\'s PPE register. Old site registers in Excel can be imported here. Open it with PPE, then PPE register, in the left menu.',
            'actions' => [
                [
                    'text' => 'Find PPE given to workers.',
                    'steps' => [
                        'Type a worker\'s name or employee number in the "Search name or employee no" box.',
                        'To see one project only, click the "All my projects" box in the top bar and choose the project.',
                        'To narrow the list, choose an Item or a Reason, or pick dates in From and To.',
                        'In Workers, choose Our employees or Subcontractors to see only one group.',
                        'Tick Only deductions to see only PPE the workers pay for.',
                        'Click Clear filters to see everything again.',
                    ],
                    'result' => 'The number cards at the top show how many items, pieces and deductions (AED) match.',
                    'permission' => 'ppe.given.view',
                ],
                [
                    'text' => 'Download the register as Excel.',
                    'steps' => [
                        'Set the filters you want, for example your project and this month\'s dates.',
                        'Click Download Excel at the top right.',
                    ],
                    'result' => 'You get the Site PPE Register Summary (PR-029-01-F02) with the rows that match your filters.',
                    'permission' => 'ppe.given.export',
                ],
                [
                    'text' => 'Open a worker\'s PPE.',
                    'steps' => [
                        'Click the worker\'s name in the list.',
                    ],
                    'result' => 'Their profile opens at the PPE section, with everything they were given.',
                    'permission' => 'ppe.given.view',
                ],
                [
                    'text' => 'Import an old site PPE register from Excel.',
                    'steps' => [
                        'Click Import old registers at the top right.',
                        'Drop the site\'s Excel file (.xlsx, one row per item given, like form PR-029-01-F02) in the upload box.',
                        'Choose the Project the PPE was given on. Check the Sheet, the "Row with the column names", and under Match columns that each column is matched: Employee no (Tally No), Date issued and PPE description are needed.',
                        'Under PPE in the file, check the Item and Colour chosen for each description in the file. Under Reasons in the file, choose Our reason for each reason written in the file.',
                        'Under Rows without a reason, choose the reason for the First time a worker got an item and for Later times. If the file says DEDUCTION without an amount, type the amount in "Deduction when the file has no amount (AED)".',
                        'Every change checks the file again. When the numbers under Preview look right, click Import.',
                    ],
                    'result' => 'The PPE is added to each worker\'s history and to this register. Rows the app already has (same worker, item and date) are skipped, so importing a file twice adds nothing. Click Download rows not imported to get the rows with a problem in Excel, fix them and import that file.',
                    'permission' => 'ppe.given.import',
                ],
            ],
        ],

        'ppe.monthly' => [
            'title' => 'Monthly PPE report',
            'route' => '/ppe/monthly',
            'intro' => 'What PPE was given in a month and what workers or subcontractors pay for it, like the site\'s monthly issue sheet. Open it with PPE, then Monthly PPE report, in the left menu.',
            'actions' => [
                [
                    'text' => 'See how much PPE was given in a month.',
                    'steps' => [
                        'In Month, choose the month you want (this month is shown first).',
                        'To see one project only, click the "All my projects" box in the top bar and choose the project.',
                        'In Workers, choose Our employees or Subcontractors to see only one group.',
                        'The PPE given table shows each item and colour / size with the pieces given. By reason shows why it was given, and By project (when all projects are shown) shows each site.',
                    ],
                    'result' => 'The line at the top shows the pieces given, how many workers got PPE and the total deductions (AED). PPE a worker brought from another project is not counted.',
                    'permission' => 'ppe.reports.view',
                ],
                [
                    'text' => 'See the deductions for the month.',
                    'steps' => [
                        'Choose the Month, and the project in the top bar if you want one site.',
                        'Scroll down to the Deductions table: one row for each time PPE was given that someone pays for.',
                        'Charged to shows Worker (taken from the salary) or the subcontractor\'s name.',
                        'Click a worker\'s name to open their profile at the PPE section.',
                    ],
                    'result' => 'The Deductions heading shows how many deductions there are and their total (AED).',
                    'permission' => 'ppe.reports.view',
                ],
                [
                    'text' => 'Download the month as Excel.',
                    'steps' => [
                        'Choose the Month, Workers and project you want.',
                        'Click Download Excel at the top right.',
                    ],
                    'result' => 'You get one Excel file with the sheets PPE given, By reason, By project (when all projects are shown) and Deductions.',
                    'permission' => 'ppe.reports.export',
                ],
            ],
        ],

        'ppe.allotments' => [
            'title' => 'Project stock',
            'route' => '/ppe/allotments',
            'intro' => 'PPE the central store sent to each project, and what is left after giving it to workers. Open it with PPE, then Project stock, in the left menu.',
            'actions' => [
                [
                    'text' => 'See how much PPE a project has left.',
                    'steps' => [
                        'Click the "All my projects" box in the top bar and choose the project.',
                        'The Stock table shows each item and colour / size: Sent (from the store), Given (to workers) and Left.',
                    ],
                    'result' => 'A red number under Left means more was given than the store sent: check for a missing delivery.',
                    'permission' => 'ppe.stock.view',
                ],
                [
                    'text' => 'Record PPE sent to a project.',
                    'steps' => [
                        'Click New allotment at the top right.',
                        'Choose the Project and the Date, and type the delivery note number in Reference.',
                        'Choose each Item, its Colour / size and the Quantity. Click Add item for more lines.',
                        'Click Save.',
                    ],
                    'result' => 'The allotment appears in the Allotments list and the project\'s stock goes up.',
                    'permission' => 'ppe.stock.add',
                ],
                [
                    'text' => 'Change an allotment.',
                    'steps' => [
                        'In the Allotments list, click the pencil icon on the row.',
                        'Change what is wrong and click Save.',
                    ],
                    'result' => 'The project\'s stock is worked out again.',
                    'permission' => 'ppe.stock.edit',
                ],
                [
                    'text' => 'Delete an allotment.',
                    'steps' => [
                        'In the Allotments list, click the bin icon on the row.',
                        'Click Delete allotment to confirm.',
                    ],
                    'result' => 'The project\'s stock is worked out again.',
                    'permission' => 'ppe.stock.delete',
                ],
            ],
        ],

        'ppe.settings' => [
            'title' => 'PPE items',
            'route' => '/ppe/settings',
            'intro' => 'The list of PPE that can be given to workers, with colours, sizes, ERP item codes and how long each item lasts. Open it with PPE, then PPE items, in the left menu.',
            'actions' => [
                [
                    'text' => 'Find a PPE item.',
                    'steps' => [
                        'Type in Search item, colour, size or ERP code at the top of the page. You can type more than one word, for example shoes 42.',
                        'Click the item in the list to open it.',
                        'Empty the search box to see all items again.',
                    ],
                    'result' => 'The list shows only the items that match. When the match is a colour, size, who it is for or an ERP item code, the opened item shows only the variants that match.',
                    'permission' => 'ppe.items.view',
                ],
                [
                    'text' => 'Add a PPE item and set how long it lasts.',
                    'steps' => [
                        'Click New item at the top right.',
                        'Type the name, choose the unit (pieces, pairs, cartons or boxes) and type the validity in days, for example 180 for six months.',
                        'Leave validity empty for items that never expire.',
                        'Click Save.',
                    ],
                    'result' => 'The item appears in the list and can be given to workers.',
                    'permission' => 'ppe.items.add',
                ],
                [
                    'text' => 'Change an item\'s validity or name.',
                    'steps' => [
                        'Click the item in the list.',
                        'Click Edit, change the validity or name, and click Save.',
                    ],
                    'result' => 'New issues use the new validity. Items already given keep the expiry date they were given with.',
                    'permission' => 'ppe.items.edit',
                ],
                [
                    'text' => 'Use an item\'s validity for items already given too.',
                    'steps' => [
                        'Click the item in the list, then click Edit.',
                        'Type the new Validity (days), or leave it as it is if you changed it before.',
                        'Tick Also apply to items already given.',
                        'Click Save.',
                    ],
                    'result' => 'The expiry date of every such item that workers hold is worked out again from the day it was given. A message says how many changed, and those that are now due or expired show on the Expiring PPE page.',
                    'permission' => 'ppe.items.edit',
                ],
                [
                    'text' => 'Add colours, sizes and ERP item codes.',
                    'steps' => [
                        'Click the item in the list.',
                        'Click Add variant.',
                        'Fill in the colour, size and who it is for (labour, staff or engineer); leave a box empty if it does not apply.',
                        'Type the ERP item code if the store has one, and click Save.',
                    ],
                    'permission' => 'ppe.items.add',
                ],
                [
                    'text' => 'Import items and ERP codes from Excel.',
                    'steps' => [
                        'Click Import at the top right and choose the Excel (.xlsx) file.',
                        'Check the sheet and the row that has the column names; change them if they are wrong.',
                        'Under Match columns, choose which Excel column holds each detail. Item name is required; choose Not in file for anything the file does not have.',
                        'If sizes and labour or staff are written inside the description (for example "SAFETY SHOE FOR LABOUR - SIZE 42"), tick Take size and For from the description.',
                        'Read the preview: how many items and variants will be added or updated, and which rows have problems.',
                        'Click Import to save.',
                    ],
                    'result' => 'Items and variants are added. A row whose ERP item code already exists updates that variant instead of adding a second one. Rows with problems are skipped.',
                    'permission' => 'ppe.items.import',
                ],
                [
                    'text' => 'Change a colour, size or ERP item code, or stop using an item or a variant.',
                    'steps' => [
                        'Click the item in the list.',
                        'To change a variant, click the three dots on its row, then Edit. Click Save when done.',
                        'To stop using the item or one variant, turn off its Active switch.',
                    ],
                    'result' => 'What is not active is no longer offered when giving PPE. Workers\' past records still show it.',
                    'permission' => 'ppe.items.edit',
                ],
                [
                    'text' => 'Delete an item or a variant.',
                    'steps' => [
                        'Click the item in the list.',
                        'Click the three dots next to the item\'s buttons or on the variant\'s row, then Delete.',
                        'Click Delete item or Delete variant to confirm.',
                    ],
                    'result' => 'It is no longer offered when giving PPE. Workers\' past records still show it.',
                    'permission' => 'ppe.items.delete',
                ],
            ],
        ],

        'ppe.reasons' => [
            'title' => 'PPE reasons',
            'route' => '/ppe/reasons',
            'intro' => 'Why PPE is given to a worker (first issue, damaged, missing...) and whether the worker pays for it. Open it with PPE, then PPE reasons, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the reasons.',
                    'steps' => [
                        'Open the page with PPE, then PPE reasons, in the left menu.',
                        'Each row shows the reason, whether the worker pays and how much.',
                    ],
                    'permission' => 'ppe.reasons.view',
                ],
                [
                    'text' => 'Add a reason.',
                    'steps' => [
                        'Click New reason at the top right.',
                        'Type the reason, for example "Damaged".',
                        'Turn on Worker pays if the cost is taken from the worker\'s salary.',
                        'If the worker always pays the same amount, type it in Deduction amount (AED). Leave it empty to type the amount each time PPE is given.',
                        'Click Save.',
                    ],
                    'result' => 'The reason is offered when giving PPE.',
                    'permission' => 'ppe.reasons.add',
                ],
                [
                    'text' => 'Change a reason or its deduction.',
                    'steps' => [
                        'Find the reason in the list, click the three dots on its row, then Edit.',
                        'Change the name, Worker pays or Deduction amount (AED).',
                        'Click Save.',
                    ],
                    'result' => 'PPE given from now on uses the new values. PPE already given keeps the amount it had.',
                    'permission' => 'ppe.reasons.edit',
                ],
                [
                    'text' => 'Stop using a reason.',
                    'steps' => [
                        'Turn off Active on the reason\'s row.',
                    ],
                    'result' => 'It is no longer offered when giving PPE. Past records still show it.',
                    'permission' => 'ppe.reasons.edit',
                ],
                [
                    'text' => 'Delete a reason.',
                    'steps' => [
                        'Find the reason in the list, click the three dots on its row, then Delete.',
                        'Click Delete reason to confirm.',
                    ],
                    'result' => 'It is no longer offered when giving PPE. Past records still show it.',
                    'permission' => 'ppe.reasons.delete',
                ],
            ],
        ],

        'ppe.kits' => [
            'title' => 'Standard kits',
            'route' => '/ppe/kits',
            'intro' => 'Ready-made lists of PPE, for example everything a new worker gets. When giving PPE, choosing a kit fills in all its items at once. Open it with PPE, then Standard kits, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the standard kits.',
                    'steps' => [
                        'Open the page with PPE, then Standard kits, in the left menu.',
                        'Each row shows the kit and the items in it.',
                    ],
                    'permission' => 'ppe.kits.view',
                ],
                [
                    'text' => 'Make a standard kit.',
                    'steps' => [
                        'Click New kit at the top right.',
                        'Type the Kit name, for example "New worker".',
                        'Choose each Item and the Qty. Choose a Colour / size only if it is always the same (for example a yellow helmet); leave it on "Choose when giving" for sizes that differ per worker.',
                        'Click Add item for more lines, or the cross on a line to remove it.',
                        'Click Save.',
                    ],
                    'result' => 'The kit is offered in Standard kit when giving PPE.',
                    'permission' => 'ppe.kits.add',
                ],
                [
                    'text' => 'Change a kit.',
                    'steps' => [
                        'Find the kit in the list, click the three dots on its row, then Edit.',
                        'Change the name or the items.',
                        'Click Save.',
                    ],
                    'result' => 'PPE given from now on uses the new list. PPE already given does not change.',
                    'permission' => 'ppe.kits.edit',
                ],
                [
                    'text' => 'Stop using a kit.',
                    'steps' => [
                        'Turn off Active on the kit\'s row.',
                    ],
                    'result' => 'It is no longer offered when giving PPE.',
                    'permission' => 'ppe.kits.edit',
                ],
                [
                    'text' => 'Delete a kit.',
                    'steps' => [
                        'Find the kit in the list, click the three dots on its row, then Delete.',
                        'Click Delete kit to confirm.',
                    ],
                    'result' => 'It is no longer offered when giving PPE.',
                    'permission' => 'ppe.kits.delete',
                ],
            ],
        ],

        'admin.projects' => [
            'title' => 'Projects',
            'route' => '/projects',
            'intro' => 'Every site and department employees can belong to. Most come from the ERP or the employee Excel file; here you can add one yourself. Open it with Projects, then Projects again, in the left menu.',
            'actions' => [
                [
                    'text' => 'See every project and department.',
                    'steps' => [
                        'Find one with Search code or name, or with the Type and Status boxes.',
                    ],
                    'permission' => 'admin.projects.view',
                ],
                [
                    'text' => 'Add a project or a department.',
                    'steps' => [
                        'Click Add project at the top right.',
                        'Type the Code. If the ERP has this project, use exactly the same code, for example P165, so the ERP sync does not add it a second time.',
                        'Type the Name.',
                        'Under Type, choose Project for a site, or Department for an office or a store.',
                        'Client, City, Starts and Ends can stay empty. The end date cannot be before the start date.',
                        'Click Add project.',
                    ],
                    'result' => 'It appears in the list, in the project box in the top bar, and wherever you choose a project.',
                    'permission' => 'admin.projects.add',
                ],
                [
                    'text' => 'Change a project, or mark it on hold or closed.',
                    'steps' => [
                        'Find it with Search code or name, or with the Type and Status boxes.',
                        'Click the pencil on its row.',
                        'Change what you need. Under Status, choose Active, On hold or Closed.',
                        'Click Save.',
                    ],
                    'result' => 'Employees and records stay on the project. A closed project can still be chosen in the app; the status only shows on this page.',
                    'permission' => 'admin.projects.edit',
                ],
                [
                    'text' => 'Set up a project: its packages, towers and departments.',
                    'steps' => [
                        'Click Set up at the end of the row of the project.',
                        'The page Project setup opens for that project. Add its packages, towers and departments there.',
                    ],
                    'result' => 'The project is also chosen in the project box in the top bar. A project that is not in that box has no Set up button.',
                    'permission' => 'org-chart.towers.view',
                ],
            ],
        ],

        'admin.settings' => [
            'title' => 'Settings',
            'route' => '/admin/settings',
            'intro' => 'Limits and the daily alerts (email or in the app). Open it with Admin, then Settings, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the limits the app uses.',
                    'steps' => [
                        'Look under Limits. The line next to each number says where it is used.',
                    ],
                    'permission' => 'admin.settings.view',
                ],
                [
                    'text' => 'Change the limits, such as the due-soon window or the days before a transfer request.',
                    'steps' => [
                        'Change the numbers under Limits (each shows its default).',
                        'Click Save settings.',
                    ],
                    'result' => 'The app uses the new numbers from now on. The line next to each number says where.',
                    'permission' => 'admin.settings.edit',
                ],
                [
                    'text' => 'See the alert rules, and who would get an alert today.',
                    'steps' => [
                        'Look under Alert rules: each row shows the alert, the roles that receive it and the channel.',
                        'Click Preview today to see who would get an alert today.',
                    ],
                    'permission' => 'admin.alert-rules.view',
                ],
                [
                    'text' => 'Set up an alert (email or in the app).',
                    'steps' => [
                        'Under Alert rules, click New rule.',
                        'Choose the alert (for example PPE expiring or expired), how many days ahead to look, and which roles receive it.',
                        'Under Channel, choose Email or In the app. For both, add one rule of each. Click Add rule.',
                    ],
                    'result' => 'Alerts go out every morning at 07:00.',
                    'permission' => 'admin.alert-rules.add',
                ],
                [
                    'text' => 'Change or pause an alert.',
                    'steps' => [
                        'Click the three dots on the rule and choose Edit, change what you need, then save.',
                        'Choose Pause to stop it for now, and Activate to start it again.',
                    ],
                    'permission' => 'admin.alert-rules.edit',
                ],
                [
                    'text' => 'Delete an alert.',
                    'steps' => [
                        'Click the three dots on the rule and choose Delete, then Delete rule.',
                    ],
                    'permission' => 'admin.alert-rules.delete',
                ],
            ],
        ],

        'admin.menu' => [
            'title' => 'Sidebar menu',
            'route' => '/admin/settings/menu',
            'intro' => 'The items in the left menu. Open it with Admin, then Settings, then Menu.',
            'actions' => [
                [
                    'text' => 'See how the left menu is built.',
                    'steps' => [
                        'The tree shows every section and item, in the order of the menu.',
                        'The lock shows which permission a user needs to see the item.',
                    ],
                    'permission' => 'admin.menu.view',
                ],
                [
                    'text' => 'Add a menu item or a section.',
                    'steps' => [
                        'Click Add section or Add item at the top.',
                        'Choose the label, the icon, the page it opens and who can see it.',
                        'Click Add.',
                    ],
                    'permission' => 'admin.menu.add',
                ],
                [
                    'text' => 'Change or move a menu item.',
                    'steps' => [
                        'Click the item in the tree and change it on the right. Click Save.',
                        'Drag the handle on the left of an item to move it, or use the up and down arrows.',
                    ],
                    'permission' => 'admin.menu.edit',
                ],
                [
                    'text' => 'Delete a menu item.',
                    'steps' => [
                        'Click the item in the tree, then click Delete and confirm.',
                    ],
                    'result' => 'It is listed under Deleted items.',
                    'permission' => 'admin.menu.delete',
                ],
                [
                    'text' => 'Bring back a deleted item.',
                    'steps' => [
                        'Scroll down to Deleted items.',
                        'Click Restore on the item.',
                    ],
                    'permission' => 'admin.menu.add',
                ],
            ],
        ],

        'admin.erp-sync' => [
            'title' => 'ERP sync',
            'route' => '/admin/erp-sync',
            'intro' => 'Employees come from the company ERP automatically. Here you see each sync and anything it could not save. Open it with Admin, then ERP sync, in the left menu.',
            'actions' => [
                [
                    'text' => 'Bring in the latest employees from the ERP now.',
                    'steps' => [
                        'Click Sync now at the top right.',
                        'A new row appears in the list with the status Running.',
                        'Wait until it says Completed. The page updates by itself.',
                    ],
                    'result' => 'New workers are added, changed ones are updated, and project changes show as transfers.',
                    'permission' => 'admin.erp.sync',
                ],
                [
                    'text' => 'See what a sync would change, without saving.',
                    'steps' => [
                        'Click Try without saving at the top right.',
                        'Wait until the new row says Completed.',
                        'Read the numbers in the row: added, updated, transferred, left.',
                    ],
                    'result' => 'Nothing in the app changes. The row is marked Trial.',
                    'permission' => 'admin.erp.sync',
                ],
                [
                    'text' => 'See which employees could not be saved, and why.',
                    'steps' => [
                        'In the list, click Problems on a sync row.',
                        'Each line shows the employee number, the field and the reason.',
                        'Type an employee number in Search to find one person.',
                        'Fix the value in the ERP. The next sync tries that employee again.',
                    ],
                    'permission' => 'admin.erp.view',
                ],
                [
                    'text' => 'Download the problems as an Excel file.',
                    'steps' => [
                        'In the list, click Problems on a sync row.',
                        'To download only some problems, type a word or employee number in Search first.',
                        'Click Export to Excel above the problems.',
                    ],
                    'result' => 'An Excel file downloads with every problem that matches the search, not only the page on screen.',
                    'permission' => 'admin.erp.export',
                ],
            ],
        ],

        'admin.punch-devices' => [
            'title' => 'Punch devices',
            'route' => '/admin/punch-devices',
            'intro' => 'The face and finger devices where workers punch, and the project each one stands on. The app needs this to know at which site a worker is. Open it with Admin, then Punch devices, in the left menu.',
            'actions' => [
                [
                    'text' => 'See the devices and their projects.',
                    'steps' => [
                        'Type a device name or serial number in Search to find one.',
                        'The line under the title shows when the punches were last updated.',
                    ],
                    'permission' => 'attendance.devices.view',
                ],
                [
                    'text' => 'Set the project of many devices at once.',
                    'steps' => [
                        'Click Use suggestions at the top right. The app reads the project number in each device name.',
                        'Read the message and click Use suggestions again to confirm.',
                        'Look through the list and correct a device if its project is wrong.',
                    ],
                    'result' => 'Counted devices that had no project now show the suggested one. Devices you already set stay as they are.',
                    'permission' => 'attendance.devices.edit',
                ],
                [
                    'text' => 'Set or change the project of one device.',
                    'steps' => [
                        'Find the device. You can type its name or serial number in Search.',
                        'Click Edit on its row.',
                        'Under Projects, tick the project. If one device serves several projects, tick all of them.',
                        'Click Save.',
                    ],
                    'result' => 'The list of workers at another site uses the new project at once.',
                    'permission' => 'attendance.devices.edit',
                ],
                [
                    'text' => 'Leave out a device, such as one in an office.',
                    'steps' => [
                        'Click Edit on its row.',
                        'Switch off Count punches on this device.',
                        'Click Save.',
                    ],
                    'result' => 'The device shows Not counted and its punches are no longer used.',
                    'permission' => 'attendance.devices.edit',
                ],
                [
                    'text' => 'Bring in the latest punches now.',
                    'steps' => [
                        'Click Update now at the top right.',
                        'Wait until the line under the title shows the new time. The page updates by itself.',
                    ],
                    'permission' => 'attendance.devices.sync',
                ],
            ],
        ],

        'admin.audit' => [
            'title' => 'Audit log',
            'route' => '/admin/audit',
            'intro' => 'A record of who changed or viewed what. Open it with Admin, then Audit log, in the left menu.',
            'actions' => [
                [
                    'text' => 'See who changed what.',
                    'steps' => [
                        'Click Changes at the top.',
                        'Narrow it with Area, Action, User and the From and To dates, or search an employee name or number.',
                        'Each row shows who, when, and the old and new values.',
                    ],
                    'permission' => 'admin.audit.view',
                ],
                [
                    'text' => 'See who looked at sensitive data.',
                    'steps' => [
                        'Click Sensitive access at the top.',
                        'It lists who showed ID numbers, opened medical records, scanned helmets or downloaded reports.',
                    ],
                    'permission' => 'admin.audit.view',
                ],
            ],
        ],

        'account' => [
            'title' => 'My account',
            'route' => '/change-password',
            'intro' => 'Your own sign-in and screen settings.',
            'actions' => [
                [
                    'text' => 'Change your password.',
                    'steps' => [
                        'Click your name at the top right, then Change password.',
                        'Type your current password, then the new one twice.',
                        'To check what you typed, click the eye icon at the end of a box. Click it again to hide it.',
                        'Use at least 12 characters with upper and lower case, a number and a symbol. Click Save new password.',
                    ],
                ],
                [
                    'text' => 'Work on one project only.',
                    'steps' => [
                        'Click the "All my projects" box in the top bar and choose a project.',
                        'Offices are listed under Departments and building sites under Projects.',
                        'Pages then show that project only. Choose "All my projects" to go back.',
                    ],
                ],
                [
                    'text' => 'See your alerts (the bell).',
                    'steps' => [
                        'Click the bell in the top bar.',
                        'A red number on the bell shows how many new alerts you have.',
                        'Each alert lists the workers who need something, for example PPE that is expiring.',
                        'Click a worker to open their profile.',
                        'Click Mark all as read to clear the number.',
                    ],
                    'result' => 'New alerts come every morning, if one of your roles receives them (set under Admin, Settings, Alert rules).',
                ],
                [
                    'text' => 'Switch between light and dark mode.',
                    'steps' => [
                        'Click the moon (or sun) icon in the top bar.',
                    ],
                ],
                [
                    'text' => 'Get help.',
                    'steps' => [
                        'Click the (?) next to any page title to see what you can do on that page.',
                        'Click the (?) in the top bar to see everything you can do, and search it.',
                        'Click a line to open its steps.',
                    ],
                ],
            ],
        ],
    ],
];
