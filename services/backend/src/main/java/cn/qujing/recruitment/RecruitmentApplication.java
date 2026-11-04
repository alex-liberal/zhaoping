package cn.qujing.recruitment;

import org.springframework.boot.SpringApplication;
import org.springframework.boot.autoconfigure.SpringBootApplication;

/**
 * 招聘平台后端入口。业务模块放在此包的子包中，启动时由 Spring 自动发现。
 */
@SpringBootApplication
public class RecruitmentApplication {

    public static void main(String[] args) {
        // 把命令行参数交给 Spring，便于本地验证时临时指定端口。
        SpringApplication.run(RecruitmentApplication.class, args);
    }
}
