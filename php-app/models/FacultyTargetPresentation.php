<?php
/**
 * FacultyTargetPresentation Model
 * ATTS IQAC Portal — Mohamed Sathak Engineering College
 *
 * Implements the data aggregation and slide definitions for the
 * Individual Faculty Achievement Presentation.
 *
 * Scoped strictly to the authenticated faculty member and selected academic year.
 * Read-only aggregation.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/helpers.php';
require_once __DIR__ . '/Record.php';
require_once __DIR__ . '/Dashboard.php';

/**
 * Returns the authoritative list of faculty achievement metrics/categories.
 * Reuses the existing metric registry from all_metrics().
 */
function faculty_presentation_metrics(): array
{
    $base = all_metrics();

    // Enrich each base metric with icons, display titles, and field mappings
    $meta = [
        'journals' => [
            'label'       => 'Journal Publications',
            'slide_title' => 'JOURNAL PUBLICATIONS',
            'icon'        => 'file-text',
            'title_col'   => 'paper_title',
            'type_name'   => 'journal',
        ],
        'books' => [
            'label'       => 'Books / Book Chapters',
            'slide_title' => 'BOOKS / BOOK CHAPTERS',
            'icon'        => 'book-open',
            'title_col'   => 'title',
            'type_name'   => 'book',
        ],
        'conferences' => [
            'label'       => 'Conference Publications',
            'slide_title' => 'CONFERENCE PUBLICATIONS',
            'icon'        => 'award',
            'title_col'   => 'paper_title',
            'type_name'   => 'conference',
        ],
        'patents' => [
            'label'       => 'Patents & Copyrights',
            'slide_title' => 'PATENTS / COPYRIGHTS',
            'icon'        => 'shield',
            'title_col'   => 'title',
            'type_name'   => 'patent',
        ],
        'fdp' => [
            'label'       => 'Faculty Training / FDP',
            'slide_title' => 'FACULTY TRAINING / FDP / WORKSHOPS',
            'icon'        => 'briefcase',
            'title_col'   => 'title',
            'type_name'   => 'fdp',
        ],
        'mou' => [
            'label'       => 'MoU / Industry Collaborations',
            'slide_title' => 'MOUS / INDUSTRY COLLABORATIONS',
            'icon'        => 'link',
            'title_col'   => 'organization',
            'type_name'   => 'mou',
        ],
        'nptel' => [
            'label'       => 'SWAYAM-NPTEL (Faculty)',
            'slide_title' => 'ONLINE COURSES / NPTEL (FACULTY)',
            'icon'        => 'graduation',
            'title_col'   => 'course_title',
            'type_name'   => 'nptel',
        ],
        'online' => [
            'label'       => 'Online Courses',
            'slide_title' => 'ONLINE COURSES COMPLETED',
            'icon'        => 'graduation',
            'title_col'   => 'course_title',
            'type_name'   => 'online_course',
        ],
        'events' => [
            'label'       => 'Events Organized',
            'slide_title' => 'EVENTS & PROGRAMMES ORGANIZED',
            'icon'        => 'calendar',
            'title_col'   => 'event_title',
            'type_name'   => 'event',
        ],
        'nss' => [
            'label'       => 'NSS / YRC / Community Activities',
            'slide_title' => 'NSS / YRC / COMMUNITY ACTIVITIES',
            'icon'        => 'shield',
            'title_col'   => 'activity_name',
            'type_name'   => 'nss',
        ],
        'value_added' => [
            'label'       => 'Value Added Courses',
            'slide_title' => 'VALUE ADDED COURSES COORDINATED',
            'icon'        => 'book',
            'title_col'   => 'course_title',
            'type_name'   => 'value_added',
        ],
        'training' => [
            'label'       => 'Training Programmes',
            'slide_title' => 'TRAINING PROGRAMMES CONDUCTED',
            'icon'        => 'briefcase',
            'title_col'   => 'event_title',
            'type_name'   => 'training',
        ],
        'internships' => [
            'label'       => 'Student Internships (Supervised)',
            'slide_title' => 'STUDENT INTERNSHIPS (SUPERVISED)',
            'icon'        => 'briefcase',
            'title_col'   => 'title',
            'type_name'   => 'internship',
        ],
        'placements' => [
            'label'       => 'Student Placements (Coordinated)',
            'slide_title' => 'STUDENT PLACEMENTS (COORDINATED)',
            'icon'        => 'briefcase',
            'title_col'   => 'student_name',
            'type_name'   => 'placement',
        ],
        'summer_training' => [
            'label'       => 'Summer / Winter Training',
            'slide_title' => 'SUMMER / WINTER TRAINING',
            'icon'        => 'calendar',
            'title_col'   => 'title',
            'type_name'   => 'summer_training',
        ],
        'achievements' => [
            'label'       => 'Student Achievements (Mentored)',
            'slide_title' => 'STUDENT ACHIEVEMENTS (MENTORED)',
            'icon'        => 'award',
            'title_col'   => 'event_name',
            'type_name'   => 'student_achievement',
        ],
        'participations' => [
            'label'       => 'Student Participations (Mentored)',
            'slide_title' => 'STUDENT PARTICIPATIONS (MENTORED)',
            'icon'        => 'users',
            'title_col'   => 'event_name',
            'type_name'   => 'student_participation',
        ],
        'inter_institute' => [
            'label'       => 'Inter-Institute Events & Awards',
            'slide_title' => 'INTER-INSTITUTE EVENTS & AWARDS',
            'icon'        => 'award',
            'title_col'   => 'event_name',
            'type_name'   => 'inst_inter_inst_within',
        ],
        'nptel_student' => [
            'label'       => 'NPTEL (Student Certifications)',
            'slide_title' => 'NPTEL (STUDENT CERTIFICATIONS)',
            'icon'        => 'graduation',
            'title_col'   => 'course_title',
            'type_name'   => 'nptel',
        ],
    ];

    $result = [];
    $coveredTables = [];
    foreach ($base as $k => $item) {
        $result[$k] = array_merge($item, $meta[$k] ?? [
            'label'       => $item['label'] ?? ucfirst($k),
            'slide_title' => strtoupper($item['label'] ?? $k),
            'icon'        => 'file-text',
            'title_col'   => 'title',
            'type_name'   => $k,
        ]);
        if (!empty($item['table'])) {
            $coveredTables[strtolower((string) $item['table'])] = true;
        }
    }

    // Include all remaining Upload Data categories (inst_* institutional/faculty
    // sections and dynamic Form Studio generic metrics) so any data uploaded by a
    // Faculty member or Coordinator is reflected in their personal presentation.
    $instIconMap = [
        'inst_pass_percentage'        => 'bar-chart',
        'inst_college_rank'           => 'award',
        'inst_student_rank'           => 'award',
        'inst_student_cgpa'           => 'graduation',
        'inst_placement_mnc'          => 'briefcase',
        'inst_publications'           => 'file-text',
        'inst_books'                  => 'book-open',
        'inst_book_chapters'          => 'book-open',
        'inst_patents_published'      => 'shield',
        'inst_patents_granted'        => 'shield',
        'inst_copyrights'             => 'shield',
        'inst_sponsored_research'     => 'layers',
        'inst_consultancy'            => 'briefcase',
        'inst_research_centre'        => 'building',
        'inst_ipr_programmes'         => 'calendar',
        'inst_faculty_certifications' => 'graduation',
        'inst_mou_interactions'       => 'link',
        'inst_internships'            => 'briefcase',
        'inst_summer_trainings'       => 'calendar',
        'inst_student_projects'       => 'layers',
        'inst_faculty_participations' => 'briefcase',
        'inst_society_memberships'    => 'users',
        'inst_newsletters'            => 'file-text',
        'inst_student_certifications' => 'graduation',
        'inst_nss_events'             => 'shield',
        'inst_value_added_courses'    => 'book',
        'inst_sports_state'           => 'award',
        'inst_sports_national'        => 'award',
        'inst_innovation_events'      => 'target',
        'inst_iic_activities'         => 'target',
        'inst_website_updations'      => 'link',
        'inst_google_ratings'         => 'award',
        'inst_startups'               => 'target',
        'inst_alumni_chapters'        => 'users',
        'inst_awards_recognitions'    => 'award',
        'inst_spoken_tutorials'       => 'graduation',
    ];

    foreach (record_types() as $rtKey => $rt) {
        $tblLower = strtolower((string) ($rt['table'] ?? ''));
        if ($tblLower === '') {
            continue;
        }
        $isGeneric = !empty($rt['is_generic']) || $tblLower === 'generic_metric_records';
        if (!$isGeneric && isset($coveredTables[$tblLower])) {
            continue;
        }
        $coveredTables[$tblLower] = true;

        $label = (string) ($rt['label'] ?? ucfirst(str_replace('_', ' ', $rtKey)));
        $result[$rtKey] = [
            'label'       => $label,
            'slide_title' => strtoupper($label),
            'table'       => $rt['table'],
            'group'       => $isGeneric ? 'custom' : 'uploaded',
            'year'        => true,
            'icon'        => $instIconMap[$rtKey] ?? 'file-text',
            'title_col'   => $rt['title_col'] ?? 'title',
            'type_name'   => $rtKey,
            'metric_key'  => $rt['metric_key'] ?? null,
            'is_generic'  => $isGeneric,
            'is_extra'    => true,
        ];
    }

    return $result;
}

/**
 * Formats a record's display fields according to its metric category.
 */
function faculty_format_record_row(string $catKey, array $raw): array
{
    $title = '';
    $details = [];
    $doi = trim((string) ($raw['doi'] ?? ''));
    $docLink = trim((string) (
        $raw['document_link']
        ?? $raw['journal_link']
        ?? $raw['proceedings_link']
        ?? $raw['certificate_link']
        ?? $raw['appointment_order_link']
        ?? $raw['report_link']
        ?? $raw['doi_url']
        ?? $raw['book_url']
        ?? $raw['chapter_url']
        ?? $raw['youtube_url']
        ?? $raw['newsletter_url']
        ?? $raw['site_url']
        ?? ''
    ));
    if ($doi === '' && $docLink !== '' && stripos($docLink, 'doi.org/') !== false) {
        $doi = $docLink;
        $docLink = '';
    }
    if ($docLink !== '' && !preg_match('#^(https?://|/)#i', $docLink)) {
        $docLink = '';
    }
    $proofFile = trim((string) ($raw['proof_file'] ?? ''));

    switch ($catKey) {
        case 'journals':
            $title = (string) ($raw['paper_title'] ?? 'Journal Paper');
            if (!empty($raw['journal_name'])) $details[] = $raw['journal_name'];
            if (!empty($raw['journal_type'])) $details[] = 'Index: ' . $raw['journal_type'];
            if (!empty($raw['publication_year'])) $details[] = 'Year: ' . $raw['publication_year'] . (!empty($raw['publication_month']) ? '/' . $raw['publication_month'] : '');
            if (!empty($raw['issn'])) $details[] = 'ISSN: ' . $raw['issn'];
            if (!empty($raw['author_type'])) $details[] = $raw['author_type'];
            break;

        case 'books':
            $title = (string) ($raw['title'] ?? 'Book / Chapter');
            if (!empty($raw['publication_category'])) $details[] = $raw['publication_category'];
            if (!empty($raw['publisher_name'])) $details[] = 'Publisher: ' . $raw['publisher_name'];
            if (!empty($raw['isbn'])) $details[] = 'ISBN: ' . $raw['isbn'];
            if (!empty($raw['publication_year'])) $details[] = 'Year: ' . $raw['publication_year'];
            break;

        case 'conferences':
            $title = (string) ($raw['paper_title'] ?? 'Conference Paper');
            if (!empty($raw['conference_name'])) $details[] = $raw['conference_name'];
            if (!empty($raw['conference_type'])) $details[] = 'Type: ' . $raw['conference_type'];
            if (!empty($raw['conference_date'])) $details[] = 'Date: ' . $raw['conference_date'];
            if (!empty($raw['venue'])) $details[] = 'Venue: ' . $raw['venue'];
            break;

        case 'patents':
            $title = (string) ($raw['title'] ?? 'Patent / Copyright');
            if (!empty($raw['category'])) $details[] = $raw['category'];
            if (!empty($raw['patent_number'])) $details[] = 'Patent No: ' . $raw['patent_number'];
            if (!empty($raw['publication_date'])) $details[] = 'Published: ' . $raw['publication_date'];
            break;

        case 'fdp':
            $title = (string) ($raw['title'] ?? 'FDP / Training');
            if (!empty($raw['event_type'])) $details[] = $raw['event_type'];
            if (!empty($raw['organized_by'])) $details[] = 'Organizer: ' . $raw['organized_by'];
            if (!empty($raw['mode'])) $details[] = 'Mode: ' . $raw['mode'];
            if (!empty($raw['from_date'])) $details[] = 'Period: ' . $raw['from_date'] . (!empty($raw['to_date']) ? ' to ' . $raw['to_date'] : '');
            if (!empty($raw['duration'])) $details[] = 'Duration: ' . $raw['duration'];
            break;

        case 'mou':
            $title = (string) ($raw['organization'] ?? 'Industry MoU');
            if (!empty($raw['purpose'])) $details[] = 'Purpose: ' . $raw['purpose'];
            if (!empty($raw['signed_date'])) $details[] = 'Signed: ' . $raw['signed_date'];
            if (!empty($raw['valid_upto'])) $details[] = 'Valid Upto: ' . $raw['valid_upto'];
            break;

        case 'nptel':
        case 'nptel_student':
            $title = (string) ($raw['course_title'] ?? 'SWAYAM-NPTEL Course');
            if (!empty($raw['candidate_name'])) $details[] = 'Participant: ' . $raw['candidate_name'];
            if (!empty($raw['category'])) $details[] = $raw['category'];
            if (!empty($raw['session'])) $details[] = 'Session: ' . $raw['session'];
            if (!empty($raw['grade'])) $details[] = 'Grade: ' . $raw['grade'];
            break;

        case 'online':
            $title = (string) ($raw['course_title'] ?? 'Online Course');
            if (!empty($raw['provider'])) $details[] = 'Provider: ' . $raw['provider'];
            if (!empty($raw['duration'])) $details[] = 'Duration: ' . $raw['duration'];
            if (!empty($raw['month_year'])) $details[] = 'Completed: ' . $raw['month_year'];
            break;

        case 'events':
        case 'training':
            $title = (string) ($raw['event_title'] ?? 'Event');
            if (!empty($raw['event_type'])) $details[] = 'Type: ' . $raw['event_type'];
            if (!empty($raw['mode'])) $details[] = 'Mode: ' . $raw['mode'];
            if (!empty($raw['event_date'])) $details[] = 'Date: ' . $raw['event_date'];
            if (!empty($raw['resource_person'])) $details[] = 'Resource Person: ' . $raw['resource_person'];
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            break;

        case 'nss':
            $title = (string) ($raw['activity_name'] ?? 'NSS Activity');
            if (!empty($raw['activity_type'])) $details[] = $raw['activity_type'];
            if (!empty($raw['activity_date'])) $details[] = 'Date: ' . $raw['activity_date'];
            if (!empty($raw['venue'])) $details[] = 'Venue: ' . $raw['venue'];
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            break;

        case 'value_added':
            $title = (string) ($raw['course_title'] ?? 'Value Added Course');
            if (!empty($raw['mode'])) $details[] = 'Mode: ' . $raw['mode'];
            if (!empty($raw['resource_person'])) $details[] = 'Resource Person: ' . $raw['resource_person'];
            if (!empty($raw['from_date'])) $details[] = 'Period: ' . $raw['from_date'] . (!empty($raw['to_date']) ? ' to ' . $raw['to_date'] : '');
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            break;

        case 'internships':
            $title = (string) ($raw['title'] ?? 'Internship');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['industry'])) $details[] = 'Industry: ' . $raw['industry'];
            if (!empty($raw['duration'])) $details[] = 'Duration: ' . $raw['duration'];
            break;

        case 'placements':
            $title = (string) (!empty($raw['job_title']) ? $raw['job_title'] . ' at ' . ($raw['company_name'] ?? $raw['company'] ?? 'Company') : ($raw['student_name'] ?? 'Student Placement'));
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['company_name']) || !empty($raw['company'])) $details[] = 'Company: ' . (!empty($raw['company_name']) ? $raw['company_name'] : $raw['company']);
            if (!empty($raw['package_ctc']) || !empty($raw['pay_scale'])) $details[] = 'Package: ₹' . number_format((float) (!empty($raw['package_ctc']) ? $raw['package_ctc'] : $raw['pay_scale']));
            if (!empty($raw['placement_type'])) $details[] = $raw['placement_type'];
            break;

        case 'summer_training':
            $title = (string) ($raw['title'] ?? 'Summer / Winter Training');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['industry'])) $details[] = 'Industry: ' . $raw['industry'];
            if (!empty($raw['duration'])) $details[] = 'Duration: ' . $raw['duration'];
            break;

        case 'achievements':
        case 'participations':
            $title = (string) ($raw['event_name'] ?? ($raw['student_name'] ?? 'Student Activity'));
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['category'])) $details[] = $raw['category'];
            if (!empty($raw['level_secured'])) $details[] = 'Level: ' . $raw['level_secured'];
            if (!empty($raw['position_secured'])) $details[] = 'Position: ' . $raw['position_secured'];
            if (!empty($raw['organising_institution'])) $details[] = 'Org: ' . $raw['organising_institution'];
            if (!empty($raw['event_date'])) $details[] = 'Date: ' . $raw['event_date'];
            break;

        case 'inter_institute':
            $title = (string) ($raw['event_name'] ?? 'Inter-Institute Event');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['host_institution'])) $details[] = 'Host: ' . $raw['host_institution'];
            if (!empty($raw['participation_type'])) $details[] = $raw['participation_type'];
            if (!empty($raw['position_award'])) $details[] = 'Award: ' . $raw['position_award'];
            if (!empty($raw['event_date'])) $details[] = 'Date: ' . $raw['event_date'];
            break;

        case 'inst_pass_percentage':
            $title = (string) ($raw['programme'] ?? 'University Pass Percentage');
            if (!empty($raw['class_year'])) $details[] = $raw['class_year'];
            if (!empty($raw['semester'])) $details[] = $raw['semester'];
            if (!empty($raw['exam_session'])) $details[] = 'Session: ' . $raw['exam_session'];
            if (isset($raw['overall_pass_percentage'])) $details[] = 'Pass %: ' . $raw['overall_pass_percentage'] . '%';
            if (isset($raw['total_passed'], $raw['total_students'])) $details[] = $raw['total_passed'] . '/' . $raw['total_students'] . ' passed';
            break;

        case 'inst_college_rank':
        case 'inst_student_rank':
            $title = (string) ($raw['student_name'] ?? 'Rank Holder');
            if (!empty($raw['reg_no'])) $details[] = 'Reg No: ' . $raw['reg_no'];
            if (!empty($raw['programme'])) $details[] = $raw['programme'];
            if (!empty($raw['rank_val'])) $details[] = 'Rank: ' . $raw['rank_val'];
            if (!empty($raw['university_rank'])) $details[] = 'Rank: ' . $raw['university_rank'];
            if (!empty($raw['university'])) $details[] = $raw['university'];
            break;

        case 'inst_student_cgpa':
            $title = (string) ($raw['student_name'] ?? ($raw['class_year'] ?? 'Student CGPA'));
            if (!empty($raw['reg_no'])) $details[] = 'Reg No: ' . $raw['reg_no'];
            if (!empty($raw['class_year'])) $details[] = $raw['class_year'];
            if (!empty($raw['cgpa'])) $details[] = 'CGPA: ' . $raw['cgpa'];
            break;

        case 'inst_placement_mnc':
            $title = (string) ($raw['student_name'] ?? 'MNC Placement') . (!empty($raw['company_name']) ? ' — ' . $raw['company_name'] : '');
            if (!empty($raw['reg_no'])) $details[] = 'Reg No: ' . $raw['reg_no'];
            if (!empty($raw['company_type'])) $details[] = $raw['company_type'];
            if (!empty($raw['placement_status'])) $details[] = $raw['placement_status'];
            if (!empty($raw['package_ctc'])) $details[] = 'CTC: ' . $raw['package_ctc'];
            break;

        case 'inst_publications':
            $title = (string) ($raw['title'] ?? 'Quality Publication');
            if (!empty($raw['journal_name'])) $details[] = $raw['journal_name'];
            if (!empty($raw['publication_type'])) $details[] = $raw['publication_type'];
            if (!empty($raw['authors'])) $details[] = 'Authors: ' . $raw['authors'];
            if (!empty($raw['publication_date'])) $details[] = 'Date: ' . $raw['publication_date'];
            break;

        case 'inst_books':
            $title = (string) ($raw['book_title'] ?? 'Book Publication');
            if (!empty($raw['authors'])) $details[] = 'Authors: ' . $raw['authors'];
            if (!empty($raw['publisher'])) $details[] = 'Publisher: ' . $raw['publisher'];
            if (!empty($raw['isbn'])) $details[] = 'ISBN: ' . $raw['isbn'];
            break;

        case 'inst_book_chapters':
            $title = (string) ($raw['chapter_title'] ?? ($raw['book_title'] ?? 'Book Chapter'));
            if (!empty($raw['book_title'])) $details[] = 'Book: ' . $raw['book_title'];
            if (!empty($raw['authors'])) $details[] = 'Authors: ' . $raw['authors'];
            if (!empty($raw['publisher'])) $details[] = 'Publisher: ' . $raw['publisher'];
            if (!empty($raw['isbn'])) $details[] = 'ISBN: ' . $raw['isbn'];
            break;

        case 'inst_patents_published':
        case 'inst_patents_granted':
            $title = (string) ($raw['title'] ?? 'Patent');
            if (!empty($raw['patent_type'])) $details[] = $raw['patent_type'];
            if (!empty($raw['patent_number'])) $details[] = 'Patent No: ' . $raw['patent_number'];
            if (!empty($raw['inventors'])) $details[] = 'Inventors: ' . $raw['inventors'];
            if (!empty($raw['granting_authority'])) $details[] = $raw['granting_authority'];
            if (!empty($raw['grant_date'])) $details[] = 'Granted: ' . $raw['grant_date'];
            elseif (!empty($raw['publication_date'])) $details[] = 'Published: ' . $raw['publication_date'];
            break;

        case 'inst_copyrights':
            $title = (string) ($raw['title'] ?? 'Copyright');
            if (!empty($raw['copyright_number'])) $details[] = 'Reg No: ' . $raw['copyright_number'];
            if (!empty($raw['registration_date'])) $details[] = 'Registered: ' . $raw['registration_date'];
            if (!empty($raw['category'])) $details[] = $raw['category'];
            break;

        case 'inst_sponsored_research':
            $title = (string) ($raw['project_title'] ?? 'Sponsored Research');
            if (!empty($raw['funding_agency'])) $details[] = 'Agency: ' . $raw['funding_agency'];
            if (!empty($raw['project_amount'])) $details[] = 'Amount: ₹' . $raw['project_amount'] . ' Lakhs';
            if (!empty($raw['project_status'])) $details[] = $raw['project_status'];
            break;

        case 'inst_consultancy':
            $title = (string) ($raw['project_title'] ?? 'Consultancy Project');
            if (!empty($raw['client_org'])) $details[] = 'Client: ' . $raw['client_org'];
            if (!empty($raw['project_amount'])) $details[] = 'Amount: ₹' . $raw['project_amount'] . ' Lakhs';
            if (!empty($raw['project_status'])) $details[] = $raw['project_status'];
            break;

        case 'inst_research_centre':
            $title = (string) ($raw['recognition_name'] ?? 'Research Centre Recognition');
            if (!empty($raw['recognizing_authority'])) $details[] = $raw['recognizing_authority'];
            if (!empty($raw['reference_number'])) $details[] = 'Ref: ' . $raw['reference_number'];
            if (!empty($raw['recognition_date'])) $details[] = 'Date: ' . $raw['recognition_date'];
            break;

        case 'inst_ipr_programmes':
            $title = (string) ($raw['programme_title'] ?? 'IPR / Entrepreneurship Programme');
            if (!empty($raw['programme_type'])) $details[] = $raw['programme_type'];
            if (!empty($raw['organizer'])) $details[] = 'Organizer: ' . $raw['organizer'];
            if (!empty($raw['programme_date'])) $details[] = 'Date: ' . $raw['programme_date'];
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            break;

        case 'inst_faculty_certifications':
            $title = (string) ($raw['course_name'] ?? 'Faculty Online Certification');
            if (!empty($raw['provider'])) $details[] = 'Provider: ' . $raw['provider'];
            if (!empty($raw['certification_name'])) $details[] = $raw['certification_name'];
            if (!empty($raw['completion_date'])) $details[] = 'Completed: ' . $raw['completion_date'];
            if (!empty($raw['certificate_id'])) $details[] = 'ID: ' . $raw['certificate_id'];
            break;

        case 'inst_mou_interactions':
            $title = (string) ($raw['industry_name'] ?? 'Industry Interaction / MoU');
            if (!empty($raw['interaction_type'])) $details[] = $raw['interaction_type'];
            if (!empty($raw['mou_number'])) $details[] = 'MoU No: ' . $raw['mou_number'];
            if (!empty($raw['interaction_date'])) $details[] = 'Date: ' . $raw['interaction_date'];
            break;

        case 'inst_internships':
            $title = (string) ($raw['student_name'] ?? 'Student Internship') . (!empty($raw['company']) ? ' — ' . $raw['company'] : '');
            if (!empty($raw['reg_no'])) $details[] = 'Reg No: ' . $raw['reg_no'];
            if (!empty($raw['duration_weeks'])) $details[] = $raw['duration_weeks'] . ' weeks';
            if (!empty($raw['start_date'])) $details[] = $raw['start_date'] . (!empty($raw['end_date']) ? ' to ' . $raw['end_date'] : '');
            break;

        case 'inst_summer_trainings':
            $title = (string) (!empty($raw['training_title']) ? $raw['training_title'] : ($raw['student_name'] ?? 'Summer Training'));
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['organization'])) $details[] = 'Org: ' . $raw['organization'];
            if (!empty($raw['duration_days'])) $details[] = 'Duration: ' . $raw['duration_days'];
            break;

        case 'inst_student_projects':
            $title = (string) ($raw['project_title'] ?? 'Student Project');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['project_guide'])) $details[] = 'Guide: ' . $raw['project_guide'];
            if (!empty($raw['project_category'])) $details[] = $raw['project_category'];
            break;

        case 'inst_faculty_participations':
            $title = (string) ($raw['programme_title'] ?? 'Faculty Participation');
            if (!empty($raw['programme_type'])) $details[] = $raw['programme_type'];
            if (!empty($raw['organizer'])) $details[] = 'Organizer: ' . $raw['organizer'];
            if (!empty($raw['location_mode'])) $details[] = $raw['location_mode'];
            if (!empty($raw['start_date'])) $details[] = $raw['start_date'] . (!empty($raw['end_date']) ? ' to ' . $raw['end_date'] : '');
            break;

        case 'inst_society_memberships':
            $title = (string) ($raw['society_name'] ?? 'Professional Society Membership');
            if (!empty($raw['membership_type'])) $details[] = $raw['membership_type'];
            if (!empty($raw['membership_number'])) $details[] = 'No: ' . $raw['membership_number'];
            if (!empty($raw['membership_status'])) $details[] = $raw['membership_status'];
            break;

        case 'inst_newsletters':
            $title = (string) ($raw['newsletter_title'] ?? 'Newsletter');
            if (!empty($raw['volume']) || !empty($raw['issue'])) $details[] = trim(($raw['volume'] ? 'Vol. ' . $raw['volume'] : '') . ' ' . ($raw['issue'] ? 'Issue ' . $raw['issue'] : ''));
            if (!empty($raw['publication_date'])) $details[] = 'Date: ' . $raw['publication_date'];
            break;

        case 'inst_student_certifications':
            $title = (string) ($raw['course_name'] ?? 'Student Certification');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['platform'])) $details[] = 'Platform: ' . $raw['platform'];
            if (!empty($raw['completion_date'])) $details[] = 'Completed: ' . $raw['completion_date'];
            break;

        case 'inst_nss_events':
            $title = (string) ($raw['event_name'] ?? 'NSS Event');
            if (!empty($raw['event_date'])) $details[] = 'Date: ' . $raw['event_date'];
            if (!empty($raw['venue'])) $details[] = 'Venue: ' . $raw['venue'];
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            break;

        case 'inst_value_added_courses':
            $title = (string) ($raw['course_name'] ?? 'Value Added Course');
            if (!empty($raw['course_type'])) $details[] = $raw['course_type'];
            if (!empty($raw['organizer'])) $details[] = 'Organizer: ' . $raw['organizer'];
            if (!empty($raw['duration'])) $details[] = 'Duration: ' . $raw['duration'];
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            break;

        case 'inst_sports_state':
        case 'inst_sports_national':
            $title = (string) ($raw['event_name'] ?? 'Sports Event');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['sport'])) $details[] = 'Sport: ' . $raw['sport'];
            if (!empty($raw['award'])) $details[] = 'Award: ' . $raw['award'];
            elseif (!empty($raw['participation_position'])) $details[] = $raw['participation_position'];
            if (!empty($raw['venue'])) $details[] = 'Venue: ' . $raw['venue'];
            break;

        case 'inst_innovation_events':
            $title = (string) ($raw['event_name'] ?? 'Innovation Event');
            if (!empty($raw['event_type'])) $details[] = $raw['event_type'];
            if (!empty($raw['innovation_theme'])) $details[] = 'Theme: ' . $raw['innovation_theme'];
            if (!empty($raw['event_date'])) $details[] = 'Date: ' . $raw['event_date'];
            if (!empty($raw['participants'])) $details[] = 'Participants: ' . $raw['participants'];
            if (!empty($raw['outcome'])) $details[] = 'Outcome: ' . $raw['outcome'];
            break;

        case 'inst_iic_activities':
            $title = (string) ($raw['activity_name'] ?? 'IIC Activity');
            if (!empty($raw['activity_type'])) $details[] = $raw['activity_type'];
            if (!empty($raw['organizer'])) $details[] = 'Organizer: ' . $raw['organizer'];
            if (!empty($raw['activity_date'])) $details[] = 'Date: ' . $raw['activity_date'];
            break;

        case 'inst_website_updations':
            $title = (string) ($raw['update_title'] ?? 'Website Updation');
            if (!empty($raw['page_section'])) $details[] = 'Section: ' . $raw['page_section'];
            if (!empty($raw['update_date'])) $details[] = 'Date: ' . $raw['update_date'];
            break;

        case 'inst_google_ratings':
            $title = 'Google Rating: ' . ($raw['google_rating'] ?? '—') . ' / 5.0';
            if (!empty($raw['review_count'])) $details[] = 'Reviews: ' . $raw['review_count'];
            if (!empty($raw['measurement_date'])) $details[] = 'Measured: ' . $raw['measurement_date'];
            if (!empty($raw['remarks'])) $details[] = $raw['remarks'];
            break;

        case 'inst_startups':
            $title = (string) ($raw['startup_name'] ?? 'Startup');
            if (!empty($raw['founders'])) $details[] = 'Founders: ' . $raw['founders'];
            if (!empty($raw['startup_type'])) $details[] = $raw['startup_type'];
            if (!empty($raw['startup_status'])) $details[] = 'Status: ' . $raw['startup_status'];
            break;

        case 'inst_alumni_chapters':
            $title = (string) ($raw['chapter_name'] ?? 'Alumni Chapter');
            if (!empty($raw['location'])) $details[] = 'Location: ' . $raw['location'];
            if (!empty($raw['member_count'])) $details[] = 'Members: ' . $raw['member_count'];
            if (!empty($raw['chapter_status'])) $details[] = $raw['chapter_status'];
            break;

        case 'inst_awards_recognitions':
            $title = (string) ($raw['title_award'] ?? 'Award / Recognition');
            if (!empty($raw['recognition_type'])) $details[] = $raw['recognition_type'];
            if (!empty($raw['organization'])) $details[] = 'Org: ' . $raw['organization'];
            if (!empty($raw['achievement_date'])) $details[] = 'Date: ' . $raw['achievement_date'];
            break;

        case 'inst_spoken_tutorials':
            $title = (string) ($raw['course_name'] ?? 'Spoken Tutorial');
            if (!empty($raw['student_name'])) $details[] = 'Student: ' . $raw['student_name'] . (!empty($raw['reg_no']) ? ' (' . $raw['reg_no'] . ')' : '');
            if (!empty($raw['tutorial_name'])) $details[] = 'Tutorial: ' . $raw['tutorial_name'];
            if (!empty($raw['completion_date'])) $details[] = 'Completed: ' . $raw['completion_date'];
            break;

        default:
            $title = (string) (
                $raw['paper_title']
                ?? $raw['book_title']
                ?? $raw['chapter_title']
                ?? $raw['project_title']
                ?? $raw['programme_title']
                ?? $raw['event_title']
                ?? $raw['course_title']
                ?? $raw['course_name']
                ?? $raw['activity_name']
                ?? $raw['title']
                ?? $raw['event_name']
                ?? $raw['startup_name']
                ?? $raw['society_name']
                ?? $raw['recognition_name']
                ?? $raw['student_name']
                ?? ('Record #' . ($raw['id'] ?? ''))
            );
            if (!empty($raw['data_json'])) {
                $dj = json_decode((string) $raw['data_json'], true);
                if (is_array($dj)) {
                    $count = 0;
                    foreach ($dj as $dk => $dv) {
                        if ($dv === '' || $dv === null || is_array($dv)) continue;
                        $details[] = ucwords(str_replace('_', ' ', (string) $dk)) . ': ' . (string) $dv;
                        if (++$count >= 4) break;
                    }
                }
            }
            if (!empty($raw['academic_year'])) $details[] = 'AY: ' . $raw['academic_year'];
            if (!empty($raw['created_at'])) $details[] = 'Date: ' . substr((string) $raw['created_at'], 0, 10);
            break;
    }

    $status = $raw['status'] ?: 'Draft';
    $eventMode = null;
    if (!empty($raw['mode']) && in_array($catKey, ['events', 'training', 'fdp', 'value_added'], true)) {
        $eventMode = function_exists('event_mode_normalize')
            ? (event_mode_normalize($raw['mode']) ?? $raw['mode'])
            : $raw['mode'];
    }

    return [
        'id'            => (int) ($raw['id'] ?? 0),
        'title'         => $title !== '' ? $title : '(Untitled Record)',
        'meta_text'     => implode(' • ', $details),
        'doi'           => $doi,
        'doc_link'      => $docLink,
        'proof_file'    => $proofFile,
        'status'        => $status,
        'created_at'    => $raw['created_at'] ?? '',
        'academic_year' => $raw['academic_year'] ?? '',
        'event_mode'    => $eventMode,
    ];
}

/**
 * Resolves the authorized faculty profile for the authenticated user.
 * Supports Faculty and Coordinator accounts.
 *
 * Enforces server-side validation against the users table.
 * If a Coordinator cannot be mapped to a valid faculty identity or department,
 * returns null so caller can return a safe 403 error.
 */
function resolve_faculty_presentation_profile(array $user): ?array
{
    $pdo = db();
    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    // Refresh authenticated user from live database
    $stmt = $pdo->prepare("SELECT id, name, email, department, role, phone, status FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$dbUser) {
        return null;
    }

    $role = (string) ($dbUser['role'] ?? '');
    if (!in_array($role, ['Faculty', 'Coordinator'], true)) {
        return null;
    }

    $targetFaculty = $dbUser;

    // If Coordinator, check if there is an explicit linked faculty account
    if ($role === 'Coordinator') {
        // Check if there is a separate faculty user with identical email in the same department
        if (!empty($dbUser['email'])) {
            $linkStmt = $pdo->prepare("SELECT id, name, email, department, role, phone, status FROM users WHERE email = ? AND role = 'Faculty' AND id != ? LIMIT 1");
            $linkStmt->execute([$dbUser['email'], $dbUser['id']]);
            $linked = $linkStmt->fetch(PDO::FETCH_ASSOC);
            if ($linked && !empty($linked['id']) && !empty($linked['department'])) {
                $targetFaculty = $linked;
            }
        }
    }

    $dept = trim((string) ($targetFaculty['department'] ?? ''));
    if ($dept === '') {
        return null;
    }

    $facultyId = (int) $targetFaculty['id'];
    $designation = trim((string) ($targetFaculty['designation'] ?? ''));
    if ($designation === '') {
        $designation = ($targetFaculty['role'] === 'Coordinator')
            ? 'Department Coordinator'
            : (($targetFaculty['role'] === 'HoD') ? 'Head of Department' : 'Assistant Professor');
    }

    return [
        'id'          => $facultyId,
        'user_id'     => $userId,
        'name'        => (string) ($targetFaculty['name'] ?? 'Faculty Member'),
        'email'       => (string) ($targetFaculty['email'] ?? ''),
        'department'  => $dept,
        'role'        => (string) ($targetFaculty['role'] ?? $role),
        'designation' => $designation,
        'phone'       => (string) ($targetFaculty['phone'] ?? ''),
    ];
}

/**
 * Gathers the complete authorized dataset for the individual Faculty Achievement Presentation.
 * Scoped strictly to $user['id'] and the given $academicYear.
 */
function faculty_target_presentation_dataset(array $user, string $academicYear): array
{
    $pdo = db();
    $userId = (int) $user['id'];
    $academicYear = trim($academicYear);

    // Refresh faculty profile details
    $uStmt = $pdo->prepare("SELECT id, name, email, department, role, phone FROM users WHERE id = ?");
    $uStmt->execute([$userId]);
    $dbUser = $uStmt->fetch(PDO::FETCH_ASSOC);

    $facultyName = $dbUser['name'] ?? ($user['name'] ?? 'Faculty Member');
    $department  = $dbUser['department'] ?? ($user['department'] ?? 'Department');
    $role        = $dbUser['role'] ?? ($user['role'] ?? 'Faculty');

    $designation = trim((string) ($user['designation'] ?? ''));
    if ($designation === '') {
        $designation = ($role === 'HoD') ? 'Head of Department'
                     : (($role === 'Coordinator') ? 'Department Coordinator' : 'Assistant Professor');
    }

    $faculty = [
        'id'          => $userId,
        'name'        => $facultyName,
        'department'  => $department,
        'role'        => $role,
        'designation' => $designation,
        'email'       => $dbUser['email'] ?? ($user['email'] ?? ''),
    ];

    $metricsDef = faculty_presentation_metrics();

    $categories = [];
    $totalRecords = 0;
    $approvedRecords = 0;
    $pendingRecords = 0;
    $rejectedRecords = 0;
    $contributedCategories = 0;

    $activeCategorySlides = [];

    $hasJournalAuthors = function_exists('publication_authors_ready') && publication_authors_ready('journal');
    $hasBookAuthors    = function_exists('publication_authors_ready') && publication_authors_ready('book');
    $isCurrentActiveYr = ($academicYear === active_academic_year());
    $ayVars            = function_exists('academic_year_variants') ? academic_year_variants($academicYear) : [$academicYear];

    foreach ($metricsDef as $catKey => $m) {
        $table = $m['table'];
        try {
            $cols = target_record_table_columns($table);
        } catch (\Throwable $e) {
            $cols = [];
        }
        if (empty($cols)) {
            continue;
        }
        $params = [];

        if ($catKey === 'journals' && $hasJournalAuthors) {
            $sql = "SELECT DISTINCT p.* FROM `journal_publications` p
                    LEFT JOIN `journal_authors` pa ON pa.journal_id = p.id
                    WHERE (p.created_by = ? OR pa.user_id = ?)";
            $params = [$userId, $userId];
        } elseif ($catKey === 'books' && $hasBookAuthors) {
            $sql = "SELECT DISTINCT p.* FROM `book_publications` p
                    LEFT JOIN `book_authors` pa ON pa.book_id = p.id
                    WHERE (p.created_by = ? OR pa.user_id = ?)";
            $params = [$userId, $userId];
        } elseif ($catKey === 'nptel' && function_exists('nptel_faculty_owner_sql')) {
            $ownerSql = nptel_faculty_owner_sql();
            $sql = "SELECT * FROM `nptel` WHERE {$ownerSql} = ?";
            $params = [$userId];
        } elseif (!empty($m['metric_key'])) {
            $hasUserIdCol = in_array('user_id', $cols, true);
            $sql = $hasUserIdCol
                ? "SELECT * FROM `{$table}` WHERE (created_by = ? OR user_id = ?) AND metric_key = ?"
                : "SELECT * FROM `{$table}` WHERE created_by = ? AND metric_key = ?";
            $params = $hasUserIdCol ? [$userId, $userId, $m['metric_key']] : [$userId, $m['metric_key']];
        } else {
            if (!in_array('created_by', $cols, true)) {
                continue;
            }
            $sql = "SELECT * FROM `{$table}` WHERE created_by = ?";
            $params = [$userId];
        }

        if (!empty($m['where'])) {
            $sql .= " AND ({$m['where']})";
        }

        if ($academicYear !== '' && in_array('academic_year', $cols, true)) {
            $ayPh = implode(',', array_fill(0, count($ayVars), '?'));
            if (empty($m['year']) && $isCurrentActiveYr) {
                $sql .= " AND (academic_year IN ($ayPh) OR academic_year IS NULL OR academic_year = '')";
            } else {
                $sql .= " AND academic_year IN ($ayPh)";
            }
            foreach ($ayVars as $v) {
                $params[] = $v;
            }
        }
        $sql .= " ORDER BY created_at DESC, id DESC";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            $rows = [];
        }

        $pubAuthors = [];
        if (($catKey === 'journals' || $catKey === 'books') && !empty($rows) && function_exists('publication_authors_for')) {
            $pubType = $catKey === 'journals' ? 'journal' : 'book';
            $pubAuthors = publication_authors_for($pubType, array_column($rows, 'id'));
        }

        $catTotal = count($rows);
        $catApproved = 0;
        $catPending = 0;
        $catRejected = 0;
        $formattedRecords = [];

        foreach ($rows as $r) {
            $s = $r['status'] ?: 'Draft';
            if ($s === 'Approved') {
                $catApproved++;
                $approvedRecords++;
            } elseif ($s === 'Rejected') {
                $catRejected++;
                $rejectedRecords++;
            } else {
                $catPending++;
                $pendingRecords++;
            }

            $formatted = faculty_format_record_row($catKey, $r);
            $recId = (int) ($r['id'] ?? 0);
            if (!empty($pubAuthors[$recId]) && function_exists('publication_authors_text')) {
                $authText = publication_authors_text($pubAuthors[$recId]);
                if ($authText !== '') {
                    $formatted['meta_text'] = 'Authors: ' . $authText . ($formatted['meta_text'] !== '' ? ' • ' . $formatted['meta_text'] : '');
                }
            }
            $formatted['type_key'] = $catKey;
            $formatted['type_name'] = $m['type_name'] ?? $catKey;
            $formattedRecords[] = $formatted;
        }

        $totalRecords += $catTotal;

        $catSummary = [
            'key'         => $catKey,
            'label'       => $m['label'],
            'slide_title' => $m['slide_title'],
            'icon'        => $m['icon'],
            'total'       => $catTotal,
            'approved'    => $catApproved,
            'pending'     => $catPending,
            'rejected'    => $catRejected,
            'records'     => $formattedRecords,
            'has_records' => ($catTotal > 0),
            'verification_pct' => ($catTotal > 0) ? round(($catApproved / $catTotal) * 100, 1) : 0,
        ];

        if (empty($m['is_extra']) || $catTotal > 0) {
            $categories[$catKey] = $catSummary;
        }

        if ($catTotal > 0) {
            $contributedCategories++;
            $activeCategorySlides[] = $catSummary;
        }
    }

    $verificationRate = ($totalRecords > 0)
        ? round(($approvedRecords / $totalRecords) * 100, 1)
        : 0.0;

    $summary = [
        'total_records'          => $totalRecords,
        'approved_records'       => $approvedRecords,
        'pending_records'        => $pendingRecords,
        'rejected_records'       => $rejectedRecords,
        'categories_contributed' => $contributedCategories,
        'verification_rate'      => $verificationRate,
        'academic_year'          => $academicYear,
    ];

    // Compute presentation highlights
    $verifiedHighlights = [];
    foreach ($activeCategorySlides as $cs) {
        if ($cs['approved'] > 0) {
            $verifiedHighlights[] = $cs['approved'] . ' Verified ' . $cs['label'];
        }
    }

    // Determine total slides:
    // Slide 1: Faculty Overall Achievement Summary
    // Slide 2: My Achievements by Category
    // Slides 3..N: Individual Category Detail Slides (1 per active category, minimum 1 if empty)
    // Final Slide: Final Faculty Achievement Summary
    $catSlidesCount = max(1, count($activeCategorySlides));
    $totalSlides = 2 + $catSlidesCount + 1;

    return [
        'faculty'                => $faculty,
        'academic_year'          => $academicYear,
        'summary'                => $summary,
        'categories'             => $categories,
        'active_category_slides' => $activeCategorySlides,
        'total_slides'           => $totalSlides,
        'verified_highlights'    => $verifiedHighlights,
    ];
}
